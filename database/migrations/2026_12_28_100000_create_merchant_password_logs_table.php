<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Log perubahan password akun merchant/kasir (profil merchant PWA).
 * Hanya menyimpan metadata (siapa, kapan, IP, perangkat) — password
 * tetap di-hash di tabel users dan tidak pernah ditulis ke log ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_password_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('merchant_id')->nullable()->constrained('merchants')->nullOnDelete();
            $table->timestamp('changed_at');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'changed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_password_logs');
    }
};
