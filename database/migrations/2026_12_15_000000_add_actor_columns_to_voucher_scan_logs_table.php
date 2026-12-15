<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('voucher_scan_logs', function (Blueprint $table) {
            // Self-scan konsumen tidak punya merchant pemindai.
            $table->unsignedBigInteger('scanned_by_merchant_id')->nullable()->change();

            $table->unsignedBigInteger('scanned_by_user_id')
                ->nullable()
                ->after('scanned_by_merchant_id');

            $table->string('scan_mode', 20)
                ->default('cashier')
                ->after('scanned_by_user_id');

            $table->foreign('scanned_by_user_id')
                ->references('id')
                ->on('user_publics')
                ->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('voucher_scan_logs', function (Blueprint $table) {
            $table->dropForeign(['scanned_by_user_id']);
            $table->dropColumn(['scanned_by_user_id', 'scan_mode']);
            $table->unsignedBigInteger('scanned_by_merchant_id')->nullable(false)->change();
        });
    }
};
