<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Permintaan perubahan admin klub (Fase C memakainya).
 *
 * Admin klub (maks 3: ketua, sekretaris, bendahara) ditunjuk Tjahaja Baru.
 * Perubahan peran diajukan pengurus dan berlaku setelah disetujui admin
 * Backpack. Berita acara rapat disimpan di disk privat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_admin_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained('clubs')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('user_publics')->cascadeOnDelete();

            // add | replace | remove
            $table->string('action', 10);
            // ketua | sekretaris | bendahara
            $table->string('role', 20);

            $table->foreignId('current_user_id')->nullable()->constrained('user_publics')->nullOnDelete();
            $table->foreignId('new_user_id')->nullable()->constrained('user_publics')->nullOnDelete();
            $table->string('new_name', 120)->nullable();
            $table->string('new_phone', 20)->nullable();

            $table->text('reason');
            $table->string('berita_acara_path')->nullable();

            // pending | approved | rejected
            $table->string('status', 12)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('decision_note', 255)->nullable();

            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['club_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_admin_change_requests');
    }
};
