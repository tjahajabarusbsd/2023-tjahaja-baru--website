<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ulasan kuliner berstruk.
 *
 * Satu struk hanya boleh dipakai satu kali oleh satu akun:
 * `receipt_hash` unik = sha256(file struk + nama merchant + tanggal + total).
 * Point baru diberikan saat admin menyetujui (status = approved).
 * Foto struk disimpan di disk privat, bukan public/uploads.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('culinary_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_public_id')->constrained('user_publics')->cascadeOnDelete();
            $table->foreignId('place_id')->constrained('culinary_places')->cascadeOnDelete();

            // Bukti struk
            $table->string('receipt_path');
            $table->char('receipt_hash', 64)->unique();
            $table->date('receipt_date');
            $table->unsignedBigInteger('receipt_total');
            $table->string('receipt_merchant_name', 150);

            // Ulasan tempat: {design, service, price} 1-5, lengkap atau null
            $table->json('place_ratings')->nullable();
            $table->text('comment')->nullable();

            // pending | approved | rejected
            $table->string('status', 12)->default('pending');
            $table->string('reject_reason', 255)->nullable();

            // Disiapkan untuk tahap OCR: none | pending | done | failed
            $table->string('ocr_status', 12)->default('none');
            $table->json('ocr_data')->nullable();

            $table->unsignedInteger('points_awarded')->default(0);
            $table->timestamp('points_awarded_at')->nullable();

            // Jejak moderasi (tidak diekspos ke endpoint publik)
            $table->foreignId('moderated_by')->nullable()
                ->constrained('staffs')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();

            // Bukti persetujuan ketentuan
            $table->timestamp('agreed_at')->nullable();
            $table->string('terms_version', 10)->default('v1');

            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['user_public_id', 'created_at']);
            $table->index(['place_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('culinary_reviews');
    }
};
