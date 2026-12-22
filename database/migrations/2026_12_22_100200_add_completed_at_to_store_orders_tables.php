<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accessory_orders', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->after('cancelled_at');
        });

        Schema::table('apparel_orders', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->after('cancelled_at');
        });

        // Backfill: order completed sebelum kolom ini ada memakai waktu Point
        // diberikan, atau terakhir kali baris diperbarui.
        foreach (['accessory_orders', 'apparel_orders'] as $table) {
            DB::table($table)
                ->where('status', 'completed')
                ->whereNull('completed_at')
                ->update([
                    'completed_at' => DB::raw('COALESCE(poin_diberikan_at, updated_at)'),
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('accessory_orders', function (Blueprint $table) {
            $table->dropColumn('completed_at');
        });

        Schema::table('apparel_orders', function (Blueprint $table) {
            $table->dropColumn('completed_at');
        });
    }
};
