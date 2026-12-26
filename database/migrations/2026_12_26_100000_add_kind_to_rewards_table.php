<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Membedakan reward hadiah langsung (mis. kopi) dan reward diskon
 * (potongan harga yang diterapkan kasir). Reward lama yang sudah punya
 * discount_type/discount_value otomatis dianggap diskon.
 *
 * Sekaligus merapikan nilai discount_type lama 'nominal' menjadi 'amount'
 * agar cocok dengan validasi form (percentage|amount).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rewards', function (Blueprint $table) {
            $table->string('kind', 20)->default('hadiah')->after('type');
        });

        DB::table('rewards')
            ->where(function ($query) {
                $query->whereNotNull('discount_type')
                    ->orWhereNotNull('discount_value');
            })
            ->update(['kind' => 'diskon']);

        DB::table('rewards')
            ->where('discount_type', 'nominal')
            ->update(['discount_type' => 'amount']);
    }

    public function down(): void
    {
        Schema::table('rewards', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};
