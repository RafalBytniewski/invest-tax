<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Broker;
use App\Models\Exchange;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PruneUnusedPlStockAssetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_lists_unused_gpw_assets_without_removing_them(): void
    {
        [$unusedAsset, $usedAsset] = $this->createGpwAssets();

        $this->artisan('assets:prune-unused-pl-stock-assets')
            ->assertExitCode(0)
            ->expectsOutputToContain('Found 1 unused GPW stock asset(s).')
            ->expectsOutputToContain($unusedAsset->symbol)
            ->expectsOutputToContain('Dry-run only. No assets were removed.');

        $this->assertDatabaseHas('assets', ['id' => $unusedAsset->id]);
        $this->assertDatabaseHas('assets', ['id' => $usedAsset->id]);
    }

    public function test_execute_removes_only_unused_gpw_assets(): void
    {
        [$unusedAsset, $usedAsset] = $this->createGpwAssets();

        $this->artisan('assets:prune-unused-pl-stock-assets', ['--execute' => true])
            ->assertExitCode(0)
            ->expectsOutputToContain('Removed 1 unused GPW stock asset(s).');

        $this->assertDatabaseMissing('assets', ['id' => $unusedAsset->id]);
        $this->assertDatabaseHas('assets', ['id' => $usedAsset->id]);
        $this->assertDatabaseHas('transactions', ['asset_id' => $usedAsset->id]);
    }

    /**
     * @return array{0: Asset, 1: Asset}
     */
    private function createGpwAssets(): array
    {
        $exchange = Exchange::create([
            'name' => 'GPW',
            'symbol' => 'GPW',
            'country' => 'Poland',
            'currency' => 'PLN',
            'timezone' => 'Europe/Warsaw',
            'url' => 'https://www.gpw.pl',
            'trading_hours' => '09:00-17:00',
            'image' => '',
            'region' => 'Europe',
        ]);

        $unusedAsset = Asset::create([
            'symbol' => 'UNUSED',
            'yahoo_symbol' => 'UNUSED.WA',
            'name' => 'Unused GPW asset',
            'asset_type' => 'stock',
            'currency' => 'PLN',
            'exchange_id' => $exchange->id,
        ]);

        $usedAsset = Asset::create([
            'symbol' => 'USED',
            'yahoo_symbol' => 'USED.WA',
            'name' => 'Used GPW asset',
            'asset_type' => 'stock',
            'currency' => 'PLN',
            'exchange_id' => $exchange->id,
        ]);

        $user = User::factory()->create();
        $broker = Broker::create([
            'name' => 'Test broker',
            'type' => 'broker',
            'image' => '',
            'url' => 'https://example.test',
        ]);
        $wallet = Wallet::create([
            'user_id' => $user->id,
            'broker_id' => $broker->id,
            'name' => 'Test wallet',
            'currency' => 'PLN',
        ]);

        Transaction::create([
            'wallet_id' => $wallet->id,
            'asset_id' => $usedAsset->id,
            'type' => 'buy',
            'currency' => 'PLN',
            'quantity' => 1,
            'price_per_unit' => 100,
            'total_value' => 100,
            'date' => '2026-01-01',
        ]);

        return [$unusedAsset, $usedAsset];
    }
}
