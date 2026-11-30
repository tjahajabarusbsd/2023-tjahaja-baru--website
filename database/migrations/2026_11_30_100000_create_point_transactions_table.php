<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('point_transactions', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('user_public_id');
            $table->string('type', 20);              // earn, redeem, reverse, expire, adjustment
            $table->string('status', 20)->default('active'); // active, pending, reversed, expired
            $table->integer('points');               // positif = masuk, negatif = keluar
            $table->string('rule_key', 50);          // daily_checkin, qr_scan, voucher_redeem, ...
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('merchant_id')->nullable();
            $table->string('idempotency_key', 191)->unique();
            $table->boolean('count_toward_cap')->default(true);
            $table->timestamp('expires_at')->nullable();
            $table->string('note')->nullable();

            $table->timestamps();

            $table->index(['user_public_id', 'created_at']);
            $table->index(['user_public_id', 'type', 'status']);
            $table->index(['rule_key', 'created_at']);
            $table->index(['status', 'expires_at']);
            $table->index(['source_type', 'source_id']);

            $table->foreign('user_public_id')
                ->references('id')->on('user_publics')
                ->onDelete('cascade');

            $table->foreign('merchant_id')
                ->references('id')->on('merchants')
                ->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('point_transactions');
    }
};
