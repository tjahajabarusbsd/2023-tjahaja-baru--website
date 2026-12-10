<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mokas_ads', function (Blueprint $table) {
            $table->id();
            $table->string('ad_no', 30)->unique();
            $table->foreignId('user_public_id')->constrained('user_publics')->cascadeOnDelete();

            // DATA MOTOR
            $table->string('merek_tipe');
            $table->unsignedSmallInteger('tahun');
            $table->unsignedInteger('km');
            $table->date('pajak_stnk')->nullable();
            $table->unsignedBigInteger('harga');
            $table->string('lokasi');

            // DOKUMEN & preferensi
            $table->boolean('bpkb_nama_sendiri')->default(true);
            $table->boolean('minta_taksiran')->default(false);
            $table->boolean('blur_plat')->default(true);

            // FOTO MOTOR: {"depan": "uploads/...", "samping_kiri": ...}
            $table->json('foto');

            // PERNYATAAN PENJUAL
            $table->boolean('setuju_kepemilikan')->default(false);
            $table->boolean('setuju_data')->default(false);
            $table->boolean('setuju_tanggung_jawab')->default(false);
            $table->boolean('setuju_tanpa_dp')->default(false);

            // pending | gagal | sukses
            $table->string('status', 20)->default('pending');
            $table->text('catatan_admin')->nullable();

            // Reward 1.000 Point (sekali saja per iklan)
            $table->boolean('poin_diberikan')->default(false);
            $table->timestamp('poin_diberikan_at')->nullable();

            $table->timestamps();

            $table->index(['user_public_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mokas_ads');
    }
};
