<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hubungkan permohonan jual motor bekas (mokas_ads) ke unit yang sudah
     * masuk sistem penjualan (mokas_listings, sumbernya API mokas).
     * Nullable: admin memilih unit secara manual setelah sales mokas
     * memasukkan unit tersebut ke sistem penjualan.
     */
    public function up(): void
    {
        Schema::table('mokas_ads', function (Blueprint $table) {
            $table->foreignId('mokas_listing_id')
                ->nullable()
                ->after('user_public_id')
                ->constrained('mokas_listings')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('mokas_ads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('mokas_listing_id');
        });
    }
};
