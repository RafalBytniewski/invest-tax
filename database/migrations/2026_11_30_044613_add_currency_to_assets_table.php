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
        if (! Schema::hasColumn('assets', 'currency')) {
            Schema::table('assets', function (Blueprint $table): void {
                $table->char('currency', 3)->nullable()->after('asset_type');
            });
        }

        DB::table('assets')
            ->leftJoin('exchanges', 'exchanges.id', '=', 'assets.exchange_id')
            ->select('assets.id', 'assets.asset_type', 'exchanges.currency as exchange_currency')
            ->orderBy('assets.id')
            ->chunkById(500, function ($assets): void {
                foreach ($assets as $asset) {
                    $currency = $asset->asset_type === 'crypto'
                        ? 'USD'
                        : strtoupper((string) $asset->exchange_currency);

                    if ($currency === '') {
                        continue;
                    }

                    DB::table('assets')
                        ->where('id', $asset->id)
                        ->update(['currency' => $currency]);
                }
            }, 'assets.id', 'id');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table): void {
            $table->dropColumn('currency');
        });
    }
};
