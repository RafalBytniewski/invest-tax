<?php

namespace App\Console\Commands;

use App\Models\Asset;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

class UpdateAssetPrices extends Command
{
    protected $signature = 'assets:update-prices
                            {--country=USA : Country of the exchange}';

    protected $description = 'Update asset prices using Yahoo Finance';

    public function handle(): int
    {
        $country = strtolower($this->option('country'));

        $assets = Asset::query()
            ->whereHas('exchange', function ($query) use ($country) {
                $query->where('country', $country);
            })
            ->whereNotNull('symbol')
            ->get(['id', 'symbol']);

        if ($assets->isEmpty()) {
            $this->warn("No assets found for country: {$country}");

            return self::SUCCESS;
        }

        $this->info("Found {$assets->count()} assets for {$country}.");

        $payload = $assets->map(fn ($asset) => [
            'id' => $asset->id,
            'symbol' => $asset->symbol,
        ])->values()->all();

        $inputPath = storage_path('app/market-data/input.json');
        $outputPath = storage_path('app/market-data/prices.json');

        if (! is_dir(dirname($inputPath))) {
            mkdir(dirname($inputPath), 0755, true);
        }

        file_put_contents($inputPath, json_encode($payload, JSON_THROW_ON_ERROR));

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
                'error' => $process->getErrorOutput(),
                'output' => $process->getOutput(),
            ]);

            $this->error('Python script failed.');
            $this->line($process->getErrorOutput());

            return self::FAILURE;
        }

        if (! file_exists($outputPath)) {
            $this->error('Python did not generate output file.');

            return self::FAILURE;
        }

        try {
            $data = json_decode(
                file_get_contents($outputPath),
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $imported = 0;

            foreach ($data['prices'] ?? [] as $price) {
                DB::table('asset_prices')->upsert(
                    [[
                        'asset_id' => $price['asset_id'],
                        'date' => $price['date'],
                        'close_price' => $price['close'],
                        'source' => 'yahoo',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]],
                    ['asset_id', 'date', 'source'],
                    [
                        'close_price',
                        'updated_at',
                    ]
                );

                $imported++;
            }

            $this->info("Imported {$imported} price records.");

            return self::SUCCESS;
        } catch (Throwable $exception) {
            Log::error('Price import failed', [
                'country' => $country,
                'message' => $exception->getMessage(),
            ]);

            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
