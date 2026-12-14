<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ulasan klub (Fase B memakainya).
 *
 * Ditulis hanya oleh anggota aktif yang ikut acara klub yang sudah selesai.
 * Tidak ada check-in QR untuk acara klub, jadi "hadir" berarti terdaftar
 * sebagai peserta aktif pada acara yang `end_date`-nya sudah lewat.
 *
 * Status default `approved` (langsung tampil); admin bisa menyembunyikan
 * (`hidden`). Rata-rata aspek di `clubs` dihitung ulang dari baris `approved`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained('clubs')->cascadeOnDelete();
            $table->foreignId('club_activity_id')->constrained('club_activities')->cascadeOnDelete();
            $table->foreignId('user_public_id')->constrained('user_publics')->cascadeOnDelete();

            $table->unsignedTinyInteger('rating_overall');
            $table->unsignedTinyInteger('rating_org')->nullable();
            $table->unsignedTinyInteger('rating_safety')->nullable();
            $table->unsignedTinyInteger('rating_cost')->nullable();
            $table->unsignedTinyInteger('rating_punctuality')->nullable();

            $table->text('body')->nullable();

            // approved | hidden
            $table->string('status', 12)->default('approved');
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->string('terms_version', 10)->default('v1');

            $table->timestamps();

            $table->unique(['club_id', 'club_activity_id', 'user_public_id'], 'club_reviews_activity_user_unique');
            $table->index(['club_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_reviews');
    }
};
