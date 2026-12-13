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

class PruneUnusedUsStockAssetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_lists_unused_us_assets_without_removing_them(): void
    {
        [$unusedAsset, $usedAsset] = $this->createUsAssets();

        $this->artisan('assets:prune-unused-us-stock-assets')
            ->assertExitCode(0)
            ->expectsOutputToContain('Found 1 unused NASDAQ/NYSE stock asset(s).')
            ->expectsOutputToContain($unusedAsset->symbol)
            ->expectsOutputToContain('Dry-run only. No assets were removed.');

        $this->assertDatabaseHas('assets', ['id' => $unusedAsset->id]);
        $this->assertDatabaseHas('assets', ['id' => $usedAsset->id]);
    }

    public function test_execute_removes_only_unused_us_assets(): void
    {
        [$unusedAsset, $usedAsset] = $this->createUsAssets();

        $this->artisan('assets:prune-unused-us-stock-assets', ['--execute' => true])
            ->assertExitCode(0)
            ->expectsOutputToContain('Removed 1 unused NASDAQ/NYSE stock asset(s).');

        $this->assertDatabaseMissing('assets', ['id' => $unusedAsset->id]);
        $this->assertDatabaseHas('assets', ['id' => $usedAsset->id]);
        $this->assertDatabaseHas('transactions', ['asset_id' => $usedAsset->id]);
    }

    /**
     * @return array{0: Asset, 1: Asset}
     */
    private function createUsAssets(): array
    {
        $exchange = Exchange::create([
            'name' => 'NASDAQ',
            'symbol' => 'NASDAQ',
            'country' => 'United States',
            'currency' => 'USD',
            'timezone' => 'America/New_York',
            'url' => 'https://www.nasdaq.com',
            'trading_hours' => '09:30-16:00',
            'image' => '',
            'region' => 'North America',
        ]);

        $unusedAsset = Asset::create([
            'symbol' => 'UNUSED',
            'yahoo_symbol' => 'UNUSED',
            'name' => 'Unused NASDAQ asset',
            'asset_type' => 'stock',
            'currency' => 'USD',
            'exchange_id' => $exchange->id,
        ]);

        $usedAsset = Asset::create([
            'symbol' => 'USED',
            'yahoo_symbol' => 'USED',
            'name' => 'Used NASDAQ asset',
            'asset_type' => 'stock',
            'currency' => 'USD',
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
            'currency' => 'USD',
        ]);

        Transaction::create([
            'wallet_id' => $wallet->id,
            'asset_id' => $usedAsset->id,
            'type' => 'buy',
            'currency' => 'USD',
            'quantity' => 1,
            'price_per_unit' => 100,
            'total_value' => 100,
            'date' => '2026-01-01',
        ]);

        return [$unusedAsset, $usedAsset];
    }
}
