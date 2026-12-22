<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_loyalty_level_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_public_id')->constrained('user_publics')->cascadeOnDelete();
            $table->string('from_level', 20)->nullable();
            $table->string('to_level', 20);
            $table->string('reason', 30);
            $table->timestamps();

            $table->index(['user_public_id', 'created_at'], 'user_loyalty_level_logs_user_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_loyalty_level_logs');
    }
};
