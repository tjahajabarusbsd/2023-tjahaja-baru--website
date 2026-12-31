<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receipt_transactions', function (Blueprint $table) {
            $table->foreignId('reward_claim_id')
                ->nullable()
                ->after('user_public_id')
                ->constrained('reward_claims')
                ->nullOnDelete();
            $table->timestamp('voucher_applied_at')->nullable()->after('reward_claim_id');
            $table->timestamp('reconciled_at')->nullable()->after('confirmed_at');
            $table->index(['merchant_id', 'confirmed_at']);
        });

        Schema::table('voucher_scan_logs', function (Blueprint $table) {
            $table->foreignId('receipt_transaction_id')
                ->nullable()
                ->after('reward_claim_id')
                ->constrained('receipt_transactions')
                ->nullOnDelete();
            $table->index('receipt_transaction_id');
        });
    }

    public function down(): void
    {
        Schema::table('voucher_scan_logs', function (Blueprint $table) {
            $table->dropIndex(['receipt_transaction_id']);
            $table->dropConstrainedForeignId('receipt_transaction_id');
        });

        Schema::table('receipt_transactions', function (Blueprint $table) {
            $table->dropIndex(['merchant_id', 'confirmed_at']);
            $table->dropConstrainedForeignId('reward_claim_id');
            $table->dropColumn(['voucher_applied_at', 'reconciled_at']);
        });
    }
};
