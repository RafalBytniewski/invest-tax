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
        $duplicateKeys = DB::table('asset_prices')
            ->select(['asset_id', 'date'])
            ->groupBy(['asset_id', 'date'])
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicateKeys as $duplicateKey) {
            $rows = DB::table('asset_prices')
                ->where('asset_id', $duplicateKey->asset_id)
                ->where('date', $duplicateKey->date)
                ->orderByRaw("CASE WHEN source = 'json_import' THEN 0 WHEN source = 'yahoo' THEN 1 ELSE 2 END")
                ->orderByDesc('updated_at')
                ->orderBy('id')
                ->get(['id']);

            DB::table('asset_prices')
                ->whereIn('id', $rows->skip(1)->pluck('id')->all())
                ->delete();
        }

        Schema::table('asset_prices', function (Blueprint $table): void {
            $table->dropUnique('asset_prices_asset_id_date_source_unique');
            $table->unique(['asset_id', 'date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('asset_prices', function (Blueprint $table): void {
            $table->dropUnique('asset_prices_asset_id_date_unique');
            $table->unique(['asset_id', 'date', 'source']);
        });
    }
};
