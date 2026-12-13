<?php

namespace App\Console\Commands;

use App\Models\Asset;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PruneUnusedUsStockAssets extends Command
{
    protected $signature = 'assets:prune-unused-us-stock-assets
                            {--execute : Delete the listed assets instead of only previewing them}';

    protected $description = 'Preview or remove NASDAQ and NYSE stock assets without transactions';

    /**
     * @var list<string>
     */
    private const EXCHANGE_SYMBOLS = ['NASDAQ', 'NYSE'];

    public function handle(): int
    {
        $assets = $this->unusedUsStockAssets()
            ->with('exchange:id,symbol')
            ->orderBy('symbol')
            ->get(['id', 'symbol', 'name', 'exchange_id']);

        $this->info(sprintf(
            'Found %d unused NASDAQ/NYSE stock asset(s).',
            $assets->count(),
        ));

        if ($assets->isEmpty()) {
            $this->info('Nothing to remove.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Exchange', 'Symbol', 'Name'],
            $assets->map(static fn (Asset $asset): array => [
                $asset->id,
                $asset->exchange?->symbol,
                $asset->symbol,
                $asset->name,
            ])->all(),
        );

        if (! $this->option('execute')) {
            $this->newLine();
            $this->warn('Dry-run only. No assets were removed.');
            $this->line('Run with --execute to remove exactly these assets.');

            return self::SUCCESS;
        }

        $deleted = DB::transaction(function (): int {
            $deleted = 0;

            $this->unusedUsStockAssets()
                ->chunkById(100, function ($assets) use (&$deleted): void {
                    foreach ($assets as $asset) {
                        $asset->delete();
                        $deleted++;
                    }
                });

            return $deleted;
        });

        $this->info("Removed {$deleted} unused NASDAQ/NYSE stock asset(s).");

        return self::SUCCESS;
    }

    /**
     * @return Builder<Asset>
     */
    private function unusedUsStockAssets(): Builder
    {
        return Asset::query()
            ->where('asset_type', 'stock')
            ->whereHas('exchange', function (Builder $query): void {
                $query->whereIn('symbol', self::EXCHANGE_SYMBOLS);
            })
            ->whereDoesntHave('transactions');
    }
}
