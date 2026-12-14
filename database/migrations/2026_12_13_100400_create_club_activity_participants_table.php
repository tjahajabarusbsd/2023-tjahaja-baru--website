<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Peserta acara klub.
 *
 * Bukti transfer disimpan di disk privat (`community-proofs/{user_id}`),
 * bukan `public/uploads`: tidak pernah diekspos sebagai URL publik, hanya
 * lewat signed route untuk admin klub dan admin Backpack.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_activity_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_activity_id')->constrained('club_activities')->cascadeOnDelete();
            $table->foreignId('user_public_id')->constrained('user_publics')->cascadeOnDelete();

            // pending | active | rejected | cancelled
            $table->string('status', 12)->default('pending');

            $table->string('proof_path')->nullable();
            $table->timestamp('proof_uploaded_at')->nullable();

            $table->foreignId('reviewed_by')->nullable()->constrained('user_publics')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('reject_reason', 255)->nullable();

            $table->string('terms_version', 10)->default('v1');

            $table->timestamps();

            $table->unique(['club_activity_id', 'user_public_id'], 'club_participants_activity_user_unique');
            $table->index(['user_public_id', 'status']);
            $table->index(['club_activity_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_activity_participants');
    }
};
