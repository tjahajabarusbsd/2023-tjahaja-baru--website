<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_identity_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_public_id')->constrained('user_publics')->cascadeOnDelete();
            $table->string('status', 20)->default('pending');
            // NIK disimpan terenkripsi (cast 'encrypted'), jadi butuh kolom teks.
            $table->text('nik');
            // SHA-256 NIK untuk deteksi satu NIK di banyak akun tanpa membuka isinya.
            $table->string('nik_hash', 64);
            $table->string('nama_ktp', 100);
            $table->string('foto_ktp_path')->nullable();
            $table->string('foto_selfie_path')->nullable();
            $table->timestamp('consent_at')->nullable();
            $table->string('consent_version', 20)->nullable();
            $table->text('catatan_admin')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('dokumen_dihapus_at')->nullable();
            $table->timestamps();

            $table->index(['user_public_id', 'status']);
            $table->index(['status', 'created_at']);
            $table->index('nik_hash');

            $table->foreign('reviewed_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_identity_verifications');
    }
};
