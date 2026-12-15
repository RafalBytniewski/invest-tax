<?php

namespace App\Console\Commands;

use App\Models\Asset;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Throwable;

class UpdateAssetPrices extends Command
{
    protected $signature = 'assets:update-prices
                            {--country= : Country of the exchange}
                            {--region= : Region of the exchange (currently: europe)}
                            {--all : Update all assets with a Yahoo symbol}';

    protected $description = 'Update asset prices using Yahoo Finance';

    /**
     * @var array<string, list<string>>
     */
    private const REGION_COUNTRIES = [
        'europe' => [
            'poland',
            'germany',
            'france',
            'great_britain',
        ],
    ];

    public function handle(): int
    {
        $country = strtolower(trim((string) $this->option('country')));
        $region = strtolower(trim((string) $this->option('region')));
        $updateAll = (bool) $this->option('all');

        if (! $updateAll && $country !== '' && $region !== '') {
            $this->error('The --country and --region options cannot be used together.');

            return self::FAILURE;
        }

        $updateAll = $updateAll || ($country === '' && $region === '');

        $regionCountries = self::REGION_COUNTRIES[$region] ?? null;

        if ($region !== '' && $regionCountries === null) {
            $this->error("Unsupported region: {$region}.");

            return self::FAILURE;
        }

        $countryScope = $regionCountries ?? ($country !== '' ? [$country] : []);

        $assetsQuery = Asset::query()->whereNotNull('symbol');

        if (! $updateAll) {
            $assetsQuery->whereHas('exchange', function ($query) use ($countryScope): void {
                $query->whereRaw(
                    'LOWER(country) IN ('.implode(', ', array_fill(0, count($countryScope), '?')).')',
                    $countryScope
                );
            });
        }

        $missingYahooSymbolCount = (clone $assetsQuery)
            ->where(function ($query): void {
                $query->whereNull('yahoo_symbol')
                    ->orWhere('yahoo_symbol', '');
            })
            ->count();

        $assets = $assetsQuery
            ->whereNotNull('yahoo_symbol')
            ->where('yahoo_symbol', '<>', '')
            ->get(['id', 'symbol', 'yahoo_symbol']);

        if ($assets->isEmpty()) {
            $scope = $this->scopeLabel($updateAll, $country, $region);
            $this->warn("No assets found for {$scope}.");

            if ($missingYahooSymbolCount > 0) {
                $this->warn("Skipped assets without Yahoo symbols: {$missingYahooSymbolCount}.");

                return self::FAILURE;
            }

            return self::SUCCESS;
        }

        $scope = $this->scopeLabel($updateAll, $country, $region);
        $this->info("Found {$assets->count()} assets for {$scope}.");

        $payload = $assets->map(fn ($asset) => [
            'id' => $asset->id,
            'symbol' => $asset->symbol,
            'yahoo_symbol' => $asset->yahoo_symbol,
        ])->values()->all();

        $runId = (string) Str::uuid();
        $runDirectory = storage_path("app/market-data/runs/{$runId}");
        File::ensureDirectoryExists($runDirectory);

        $inputPath = $runDirectory.'/input.json';
        $outputPath = $runDirectory.'/prices.json';

        if (file_put_contents($inputPath, json_encode($payload, JSON_THROW_ON_ERROR)) === false) {
            $this->error('Unable to write Python input file.');

            return self::FAILURE;
        }

        $process = new Process([
            'python',
            base_path('scripts/market-data/update_prices.py'),
            '--input',
            $inputPath,
            '--output',
            $outputPath,
        ]);

        $process->setTimeout(1800);
        $process->run();

        if (! $process->isSuccessful()) {
            Log::error('Yahoo Finance update failed', [
                'country' => $country,
                'region' => $region,
                'run_id' => $runId,
                'error' => $process->getErrorOutput(),
                'output' => $process->getOutput(),
            ]);

            $this->error('Python script failed.');
            $this->line($process->getErrorOutput());

            return self::FAILURE;
        }

        if (! is_file($outputPath)) {
            $this->error('Python did not generate output file.');

            return self::FAILURE;
        }

        try {
            $contents = file_get_contents($outputPath);

            if ($contents === false) {
                throw new \RuntimeException('Unable to read Python output file.');
            }

            $data = json_decode(
                $contents,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if (! is_array($data) || ! is_array($data['prices'] ?? null)) {
                throw new \RuntimeException('Python output has an invalid prices payload.');
            }

            $assetIds = $assets->pluck('id')->all();
            $rows = [];

            foreach ($data['prices'] as $price) {
                $this->validatePrice($price, $assetIds);

                $rows[] = [
                    'asset_id' => $price['asset_id'],
                    'date' => $price['date'],
                    'open_price' => $price['open'],
                    'low_price' => $price['low'],
                    'high_price' => $price['high'],
                    'close_price' => $price['close'],
                    'source' => 'yahoo',
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            $priceDates = array_values(array_unique(array_column($rows, 'date')));
            $protectedPriceKeys = DB::table('asset_prices')
                ->whereIn('asset_id', $assetIds)
                ->whereIn('date', $priceDates)
                ->where('source', 'json_import')
                ->get(['asset_id', 'date'])
                ->mapWithKeys(fn ($price): array => [$price->asset_id.'|'.$price->date => true]);

            $rows = array_values(array_filter(
                $rows,
                fn (array $row): bool => ! $protectedPriceKeys->has($row['asset_id'].'|'.$row['date'])
            ));

            DB::transaction(function () use ($rows): void {
                foreach (array_chunk($rows, 500) as $batch) {
                    DB::table('asset_prices')->upsert(
                        $batch,
                        ['asset_id', 'date'],
                        [
                            'open_price',
                            'low_price',
                            'high_price',
                            'close_price',
                            'updated_at',
                        ]
                    );
                }
            });

            $summary = is_array($data['summary'] ?? null) ? $data['summary'] : [];
            $failedAssets = is_array($data['failures'] ?? null) ? $data['failures'] : [];
            $successfulAssets = (int) ($summary['successful_assets'] ?? 0);
            $status = $missingYahooSymbolCount > 0
                || count($failedAssets) > 0
                || $successfulAssets < $assets->count()
                ? 'PARTIAL'
                : 'SUCCESS';

            $this->info("Market data update: {$status}");
            $this->line("Requested assets: {$assets->count()}");
            $this->line("Skipped assets without Yahoo symbols: {$missingYahooSymbolCount}");
            $this->line("Successful assets: {$successfulAssets}");
            $this->line('Failed assets: '.count($failedAssets));
            $this->line('Imported records: '.count($rows));

            foreach ($failedAssets as $failure) {
                $this->warn(sprintf(
                    '%s (Yahoo: %s): %s',
                    $failure['symbol'] ?? $failure['asset_id'] ?? 'unknown asset',
                    $failure['yahoo_symbol'] ?? 'unknown',
                    $failure['error'] ?? 'Unknown error'
                ));
            }

            return $status === 'SUCCESS' ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $exception) {
            Log::error('Price import failed', [
                'country' => $country,
                'region' => $region,
                'run_id' => $runId,
                'message' => $exception->getMessage(),
            ]);

            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    private function scopeLabel(bool $updateAll, string $country, string $region): string
    {
        return match (true) {
            $updateAll => 'all countries',
            $region !== '' => "region: {$region}",
            default => "country: {$country}",
        };
    }

    /**
     * @param  list<int>  $assetIds
     */
    private function validatePrice(mixed $price, array $assetIds): void
    {
        if (! is_array($price)) {
            throw new \RuntimeException('Python output contains an invalid price record.');
        }

        if (! isset($price['asset_id'], $price['date'], $price['close'])
            || ! in_array((int) $price['asset_id'], array_map('intval', $assetIds), true)
            || ! is_string($price['date'])
            || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $price['date'])
        ) {
            throw new \RuntimeException('Python output contains an incomplete price record.');
        }

        if (! is_numeric($price['close']) || ! is_finite((float) $price['close']) || (float) $price['close'] <= 0) {
            throw new \RuntimeException('Price field [close] must be a positive finite number.');
        }

        foreach (['open', 'low', 'high'] as $field) {
            if (! array_key_exists($field, $price) || $price[$field] === null) {
                throw new \RuntimeException("Price field [{$field}] is missing.");
            }

            if (! is_numeric($price[$field])
                || ! is_finite((float) $price[$field])
                || (float) $price[$field] <= 0
            ) {
                throw new \RuntimeException("Price field [{$field}] must be a positive finite number.");
            }
        }

        $low = (float) $price['low'];
        $high = (float) $price['high'];
        $close = (float) $price['close'];

        if ($low > $high || $close < $low || $close > $high) {
            throw new \RuntimeException('Price fields must satisfy low <= close <= high.');
        }
    }
}
