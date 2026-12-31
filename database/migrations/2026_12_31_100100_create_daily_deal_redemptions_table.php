<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_deal_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_deal_id')->constrained('daily_deals')->cascadeOnDelete();
            $table->foreignId('user_profile_id')->constrained('user_public_profiles')->cascadeOnDelete();
            $table->foreignId('user_public_id')->constrained('user_publics')->cascadeOnDelete();

            $table->date('deal_date');
            $table->string('kode_voucher', 32)->unique();
            // aktif | terpakai | kedaluwarsa
            $table->string('status', 20)->default('aktif');
            $table->unsignedInteger('point_used');
            $table->foreignId('point_transaction_id')->nullable()->constrained('point_transactions')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->foreignId('used_merchant_id')->nullable()->constrained('merchants')->nullOnDelete();
            $table->string('source', 20)->default('daily_deal');
            $table->timestamps();

            $table->index(['daily_deal_id', 'deal_date']);
            $table->index(['user_profile_id', 'deal_date']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_deal_redemptions');
    }
};
