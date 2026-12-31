<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_deals', function (Blueprint $table) {
            $table->unsignedInteger('point_cost')->nullable()->after('audience');
            $table->string('min_level', 20)->nullable()->after('point_cost');
            $table->unsignedInteger('daily_quota')->nullable()->after('min_level');
            $table->unsignedSmallInteger('max_per_user_per_day')->default(1)->after('daily_quota');
        });

        // Deal lama yang dulu khusus Silver sekarang memakai level minimum.
        DB::table('daily_deals')
            ->where('audience', 'khusus_silver')
            ->whereNull('min_level')
            ->update(['min_level' => 'silver']);
    }

    public function down(): void
    {
        Schema::table('daily_deals', function (Blueprint $table) {
            $table->dropColumn(['point_cost', 'min_level', 'daily_quota', 'max_per_user_per_day']);
        });
    }
};
