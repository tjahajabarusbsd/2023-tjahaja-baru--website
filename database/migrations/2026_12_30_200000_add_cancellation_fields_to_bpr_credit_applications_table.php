<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bpr_credit_applications', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable()->after('status_updated_at');
            $table->string('cancel_reason', 255)->nullable()->after('cancelled_at');
        });
    }

    public function down(): void
    {
        Schema::table('bpr_credit_applications', function (Blueprint $table) {
            $table->dropColumn(['cancelled_at', 'cancel_reason']);
        });
    }
};
