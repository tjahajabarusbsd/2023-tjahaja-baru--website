<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('voucher_scan_logs', function (Blueprint $table) {
            $table->foreignId('daily_deal_redemption_id')
                ->nullable()
                ->after('reward_claim_id')
                ->constrained('daily_deal_redemptions')
                ->nullOnDelete();
            $table->index('daily_deal_redemption_id');
        });

        Schema::table('receipt_transactions', function (Blueprint $table) {
            $table->foreignId('daily_deal_redemption_id')
                ->nullable()
                ->after('reward_claim_id')
                ->constrained('daily_deal_redemptions')
                ->nullOnDelete();
            $table->index('daily_deal_redemption_id');
        });
    }

    public function down(): void
    {
        Schema::table('receipt_transactions', function (Blueprint $table) {
            $table->dropIndex(['daily_deal_redemption_id']);
            $table->dropConstrainedForeignId('daily_deal_redemption_id');
        });

        Schema::table('voucher_scan_logs', function (Blueprint $table) {
            $table->dropIndex(['daily_deal_redemption_id']);
            $table->dropConstrainedForeignId('daily_deal_redemption_id');
        });
    }
};
