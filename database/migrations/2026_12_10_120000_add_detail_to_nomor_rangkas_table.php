<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Detail motor untuk kartu "Motor Saya" di PWA: warna, tahun, pajak STNK,
 * KM terakhir, interval oli, dan kuota servis gratis (KSG).
 * Semua nullable/default supaya data lama tetap valid dan admin bisa
 * melengkapinya bertahap.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nomor_rangkas', function (Blueprint $table) {
            $table->string('warna', 50)->nullable()->after('nama_model');
            $table->unsignedSmallInteger('tahun')->nullable()->after('warna');
            $table->date('pajak_stnk')->nullable()->after('tahun');
            $table->unsignedInteger('km_terakhir')->nullable()->after('pajak_stnk');

            $table->unsignedInteger('interval_oli_km')->default(2000)->after('km_terakhir');
            $table->unsignedTinyInteger('servis_gratis_kuota')->default(4)->after('interval_oli_km');
            $table->unsignedTinyInteger('servis_gratis_terpakai')->default(0)->after('servis_gratis_kuota');
        });
    }

    public function down(): void
    {
        Schema::table('nomor_rangkas', function (Blueprint $table) {
            $table->dropColumn([
                'warna',
                'tahun',
                'pajak_stnk',
                'km_terakhir',
                'interval_oli_km',
                'servis_gratis_kuota',
                'servis_gratis_terpakai',
            ]);
        });
    }
};
