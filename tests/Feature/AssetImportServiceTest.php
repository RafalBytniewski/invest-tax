<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Exchange;
use App\Services\Asset\AssetImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssetImportServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_sets_yahoo_symbol_from_json(): void
    {
        Exchange::create([
            'id' => 2,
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

        $filePath = tempnam(sys_get_temp_dir(), 'asset-import-');
        $this->assertNotFalse($filePath);

        file_put_contents($filePath, json_encode([
            [
                'symbol' => 'ABC',
                'yahoo_symbol' => 'ABC.WA',
                'name' => 'ABC S.A.',
                'exchange' => 'GPW',
                'currency' => 'PLN',
                'prices' => [],
                'dividends' => [],
            ],
        ], JSON_THROW_ON_ERROR));

        try {
            (new AssetImportService)->import($filePath, 'pl-stock');
        } finally {
            unlink($filePath);
        }

        $this->assertDatabaseHas('assets', [
            'symbol' => 'ABC',
            'yahoo_symbol' => 'ABC.WA',
        ]);

        $this->assertSame('ABC.WA', Asset::query()->where('symbol', 'ABC')->value('yahoo_symbol'));
    }
}
