<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keanggotaan klub.
 *
 * `user_public_id` wajib terisi: pengurus yang nomornya belum terdaftar
 * disimpan di `clubs.proposed_officers` sampai akunnya dibuat, lalu
 * ditautkan admin. Peran di luar `anggota` (ketua/sekretaris/bendahara)
 * maksimal 3 baris per klub, divalidasi di service.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained('clubs')->cascadeOnDelete();
            $table->foreignId('user_public_id')->constrained('user_publics')->cascadeOnDelete();

            // ketua | sekretaris | bendahara | anggota
            $table->string('role', 20)->default('anggota');

            // pending | active | rejected | left
            $table->string('status', 12)->default('pending');
            $table->timestamp('joined_at')->nullable();

            $table->foreignId('approved_by')->nullable()->constrained('user_publics')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('reject_reason', 255)->nullable();

            // bukti persetujuan syarat & ketentuan saat mendaftar
            $table->string('terms_version', 10)->default('v1');

            $table->timestamps();

            $table->unique(['club_id', 'user_public_id']);
            $table->index(['user_public_id', 'status']);
            $table->index(['club_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_members');
    }
};
