<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipt_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->foreignId('user_merchant_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('user_public_id')->nullable()->constrained('user_publics')->nullOnDelete();
            $table->foreignId('point_transaction_id')->nullable()->constrained('point_transactions')->nullOnDelete();
            $table->string('kode_transaksi', 30);
            $table->string('kode_struk', 40)->nullable();
            $table->string('qr_token', 64)->unique();
            $table->unsignedInteger('total_belanja');
            $table->unsignedInteger('poin');
            $table->string('status', 20)->default('waiting');
            $table->timestamp('qr_expires_at')->nullable();
            $table->timestamp('scanned_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamps();

            $table->unique(['merchant_id', 'kode_transaksi']);
            $table->unique(['merchant_id', 'kode_struk']);
            $table->index(['merchant_id', 'created_at']);
            $table->index(['merchant_id', 'status']);
            $table->index(['user_public_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_transactions');
    }
};
