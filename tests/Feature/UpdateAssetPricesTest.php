<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Exchange;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class UpdateAssetPricesTest extends TestCase
{
    use RefreshDatabase;

    public function test_europe_region_updates_assets_from_all_configured_european_countries(): void
    {
        foreach (['poland', 'germany', 'france', 'great_britain', 'usa'] as $country) {
            $exchange = $this->createExchange($country);

            Asset::create([
                'exchange_id' => $exchange->id,
                'symbol' => strtoupper($country).'-ASSET',
                'yahoo_symbol' => '',
                'name' => $country.' asset',
                'asset_type' => 'stock',
            ]);
        }

        $exitCode = Artisan::call('assets:update-prices', [
            '--region' => 'europe',
        ]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString(
            'Skipped assets without Yahoo symbols: 4.',
            Artisan::output()
        );
        $this->assertStringNotContainsString('Skipped assets without Yahoo symbols: 5.', Artisan::output());
    }

    public function test_country_and_region_filters_cannot_be_used_together(): void
    {
        $exitCode = Artisan::call('assets:update-prices', [
            '--country' => 'poland',
            '--region' => 'europe',
        ]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString(
            'The --country and --region options cannot be used together.',
            Artisan::output()
        );
    }

    private function createExchange(string $country): Exchange
    {
        return Exchange::create([
            'name' => strtoupper($country),
            'symbol' => strtoupper($country),
            'country' => $country,
            'region' => 'EU',
            'currency' => $country === 'great_britain' ? 'GBP' : 'EUR',
            'timezone' => 'Europe/Warsaw',
            'url' => 'https://example.com/'.$country,
            'trading_hours' => '09:00-17:00',
            'image' => '',
        ]);
    }
}
