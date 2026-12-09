<?php

namespace App\Console\Commands;

use App\Models\Asset;
use App\Models\Exchange;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneUnusedPlStockAssets extends Command
{
    protected $signature = 'assets:prune-unused-pl-stock-assets
                            {--execute : Delete the listed assets instead of only previewing them}';

    protected $description = 'Preview or remove GPW stock assets without transactions';

    public function handle(): int
    {
        $gpwExchange = Exchange::query()
            ->where(function ($query): void {
                $query
                    ->where('name', 'GPW')
                    ->orWhere('symbol', 'GPW');
            })
            ->first();

        if ($gpwExchange === null) {
            $this->error('Exchange GPW was not found. No assets were changed.');

            return self::FAILURE;
        }

        $assets = Asset::query()
            ->where('asset_type', 'stock')
            ->where('exchange_id', $gpwExchange->id)
            ->whereDoesntHave('transactions')
            ->orderBy('symbol')
            ->get(['id', 'symbol', 'name']);

        $this->info(sprintf(
            'Found %d unused GPW stock asset(s).',
            $assets->count(),
        ));

        if ($assets->isEmpty()) {
            $this->info('Nothing to remove.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Symbol', 'Name'],
            $assets->map(static fn (Asset $asset): array => [
                $asset->id,
                $asset->symbol,
                $asset->name,
            ])->all(),
        );

        if (! $this->option('execute')) {
            $this->newLine();
            $this->warn('Dry-run only. No assets were removed.');
            $this->line('Run with --execute to remove exactly this category of assets.');

            return self::SUCCESS;
        }

        $deleted = DB::transaction(function () use ($gpwExchange): int {
            $deleted = 0;

            Asset::query()
                ->where('asset_type', 'stock')
                ->where('exchange_id', $gpwExchange->id)
                ->whereDoesntHave('transactions')
                ->chunkById(100, function ($assets) use (&$deleted): void {
                    foreach ($assets as $asset) {
                        $asset->delete();
                        $deleted++;
                    }
                });

            return $deleted;
        });

        $this->info("Removed {$deleted} unused GPW stock asset(s).");

        return self::SUCCESS;
    }
}
