<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mokas_listings', function (Blueprint $table) {
            $table->id();

            // a_nomor dari database penjualan: satu baris = satu unit fisik.
            $table->unsignedBigInteger('external_id')->unique();

            // Snapshot untuk memudahkan admin mengenali unit (bukan sumber data
            // untuk API; nama/tahun publik tetap diambil live dari API penjualan).
            $table->string('nama')->nullable();
            $table->unsignedSmallInteger('tahun')->nullable();

            $table->unsignedBigInteger('harga')->nullable();
            $table->unsignedBigInteger('harga_dp')->nullable();
            $table->string('kondisi', 50)->nullable();
            $table->text('deskripsi')->nullable();
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mokas_listings');
    }
};
