<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetPrice;
use App\Services\Asset\AssetImportService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssetPriceIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_replaces_yahoo_price_for_same_asset_and_date_with_json_import(): void
    {
        $asset = Asset::create([
            'symbol' => 'BTC',
            'yahoo_symbol' => 'BTC-USD',
            'name' => 'Bitcoin',
            'asset_type' => 'crypto',
            'currency' => 'USD',
        ]);

        AssetPrice::create([
            'asset_id' => $asset->id,
            'date' => '2026-12-01',
            'close_price' => 100,
            'source' => 'yahoo',
        ]);

        $filePath = tempnam(sys_get_temp_dir(), 'asset-price-integrity-');
        $this->assertNotFalse($filePath);

        file_put_contents($filePath, json_encode([
            [
                'symbol' => 'BTC',
                'yahoo_symbol' => 'BTC-USD',
                'name' => 'Bitcoin',
                'prices' => [
                    [
                        'date' => '2026-12-01',
                        'close' => 200,
                    ],
                ],
                'dividends' => [],
            ],
        ], JSON_THROW_ON_ERROR));

        try {
            (new AssetImportService)->import($filePath, 'crypto');
        } finally {
            unlink($filePath);
        }

        $this->assertSame(
            1,
            AssetPrice::query()
                ->where('asset_id', $asset->id)
                ->whereDate('date', '2026-12-01')
                ->count()
        );
        $this->assertDatabaseHas('asset_prices', [
            'asset_id' => $asset->id,
            'date' => '2026-12-01',
            'close_price' => 200,
            'source' => 'json_import',
        ]);
    }

    public function test_database_rejects_two_sources_for_same_asset_and_date(): void
    {
        $asset = Asset::create([
            'symbol' => 'ETH',
            'yahoo_symbol' => 'ETH-USD',
            'name' => 'Ethereum',
            'asset_type' => 'crypto',
            'currency' => 'USD',
        ]);

        AssetPrice::create([
            'asset_id' => $asset->id,
            'date' => '2026-12-01',
            'close_price' => 100,
            'source' => 'json_import',
        ]);

        $this->expectException(QueryException::class);

        AssetPrice::create([
            'asset_id' => $asset->id,
            'date' => '2026-12-01',
            'close_price' => 200,
            'source' => 'yahoo',
        ]);
    }

    public function test_reimporting_same_history_keeps_one_price_record(): void
    {
        $filePath = tempnam(sys_get_temp_dir(), 'asset-price-integrity-');
        $this->assertNotFalse($filePath);

        file_put_contents($filePath, json_encode([
            [
                'symbol' => 'SOL',
                'name' => 'Solana',
                'prices' => [
                    [
                        'date' => '2026-12-01',
                        'close' => 150,
                    ],
                ],
                'dividends' => [],
            ],
        ], JSON_THROW_ON_ERROR));

        try {
            $service = new AssetImportService;
            $service->import($filePath, 'crypto');
            $service->import($filePath, 'crypto');
        } finally {
            unlink($filePath);
        }

        $asset = Asset::query()->where('symbol', 'SOL')->firstOrFail();

        $this->assertSame(
            1,
            AssetPrice::query()
                ->where('asset_id', $asset->id)
                ->whereDate('date', '2026-12-01')
                ->count()
        );
        $this->assertDatabaseHas('asset_prices', [
            'asset_id' => $asset->id,
            'date' => '2026-12-01',
            'close_price' => 150,
            'source' => 'json_import',
        ]);
    }
}
