<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table): void {
            if (! Schema::hasColumn('assets', 'yahoo_symbol')) {
                $table->string('yahoo_symbol')->nullable()->after('symbol');
            }
        });

        $assets = DB::table('assets')
            ->leftJoin('exchanges', 'exchanges.id', '=', 'assets.exchange_id')
            ->select([
                'assets.id',
                'assets.symbol',
                'assets.asset_type',
                'exchanges.symbol as exchange_symbol',
            ])
            ->orderBy('assets.id')
            ->get();

        foreach ($assets as $asset) {
            $exchangeSymbol = strtoupper((string) $asset->exchange_symbol);

            $yahooSymbol = match (true) {
                $asset->asset_type === 'crypto' => $asset->symbol.'-USD',
                $exchangeSymbol === 'GPW' => $asset->symbol.'.WA',
                in_array($exchangeSymbol, ['NASDAQ', 'NYSE'], true) => $asset->symbol,
                $exchangeSymbol === 'LSE' => $asset->symbol.'.L',
                $exchangeSymbol === 'XETRA' => $asset->symbol.'.DE',
                $exchangeSymbol === 'XPAR' => $asset->symbol.'.PA',
                default => $asset->symbol,
            };

            DB::table('assets')
                ->where('id', $asset->id)
                ->update(['yahoo_symbol' => $yahooSymbol]);
        }

        Schema::table('assets', function (Blueprint $table): void {
            $table->string('yahoo_symbol')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropColumn('yahoo_symbol');
        });
    }
};
