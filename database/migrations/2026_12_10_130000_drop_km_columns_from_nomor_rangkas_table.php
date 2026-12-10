<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * KM odometer diambil dari milage servis terakhir (API riwayat servis) dan
 * pengingat ganti oli memakai milage + 3.000 km, jadi kolom km_terakhir dan
 * interval_oli_km tidak dipakai lagi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nomor_rangkas', function (Blueprint $table) {
            $table->dropColumn(['km_terakhir', 'interval_oli_km']);
        });
    }

    public function down(): void
    {
        Schema::table('nomor_rangkas', function (Blueprint $table) {
            $table->unsignedInteger('km_terakhir')->nullable();
            $table->unsignedInteger('interval_oli_km')->default(2000);
        });
    }
};
