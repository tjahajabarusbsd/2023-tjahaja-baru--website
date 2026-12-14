<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accessory_orders', function (Blueprint $table) {
            $table->text('catatan_admin')->nullable()->after('note');
            $table->string('cancel_reason', 255)->nullable()->after('catatan_admin');
            $table->timestamp('cancelled_at')->nullable()->after('cancel_reason');
            $table->boolean('stok_dipotong')->default(false)->after('cancelled_at');
            $table->unsignedInteger('poin')->default(0)->after('stok_dipotong');
            $table->boolean('poin_diberikan')->default(false)->after('poin');
            $table->timestamp('poin_diberikan_at')->nullable()->after('poin_diberikan');
            $table->index(['user_public_id', 'status', 'created_at'], 'accessory_orders_user_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('accessory_orders', function (Blueprint $table) {
            $table->dropIndex('accessory_orders_user_status_idx');
            $table->dropColumn([
                'catatan_admin',
                'cancel_reason',
                'cancelled_at',
                'stok_dipotong',
                'poin',
                'poin_diberikan',
                'poin_diberikan_at',
            ]);
        });
    }
};
