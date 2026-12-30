<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('culinary_reviews', function (Blueprint $table) {
            $table->string('receipt_number', 60)->nullable()->after('receipt_merchant_name');
            $table->string('receipt_phash', 16)->nullable()->after('receipt_number');
            $table->index('receipt_number');
        });
    }

    public function down(): void
    {
        Schema::table('culinary_reviews', function (Blueprint $table) {
            $table->dropIndex(['receipt_number']);
            $table->dropColumn(['receipt_number', 'receipt_phash']);
        });
    }
};
