<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_loyalty_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_public_id')->unique()->constrained('user_publics')->cascadeOnDelete();
            $table->string('level_slug', 20)->default('bronze');
            $table->timestamp('achieved_at')->nullable();
            $table->timestamp('review_at')->nullable();
            $table->timestamp('warned_60_at')->nullable();
            $table->timestamp('warned_30_at')->nullable();
            $table->unsignedInteger('points_12m')->default(0);
            $table->unsignedInteger('transactions_12m')->default(0);
            $table->unsignedInteger('ontime_services_12m')->default(0);
            $table->timestamps();

            $table->index(['level_slug', 'review_at'], 'user_loyalty_states_level_review_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_loyalty_states');
    }
};
