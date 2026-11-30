<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reward_claims', function (Blueprint $table) {
            // Dipakai VoucherScanLogController saat voucher dinyatakan sah.
            // Sebelum ini kode menulis `used_at` padahal kolomnya belum ada.
            $table->timestamp('used_at')->nullable()->after('kode_voucher');
            $table->unsignedBigInteger('used_merchant_id')->nullable()->after('used_at');

            // Jejak ledger Point saat voucher ditukar.
            $table->unsignedBigInteger('point_transaction_id')->nullable()->after('used_merchant_id');

            $table->foreign('used_merchant_id')
                ->references('id')->on('merchants')
                ->onDelete('set null');

            $table->foreign('point_transaction_id')
                ->references('id')->on('point_transactions')
                ->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('reward_claims', function (Blueprint $table) {
            $table->dropForeign(['used_merchant_id']);
            $table->dropForeign(['point_transaction_id']);
            $table->dropColumn(['used_at', 'used_merchant_id', 'point_transaction_id']);
        });
    }
};
