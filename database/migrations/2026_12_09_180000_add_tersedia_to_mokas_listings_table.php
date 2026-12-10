<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mokas_listings', function (Blueprint $table) {
            // false kalau unit sudah tidak muncul lagi di API penjualan (terjual/ditarik).
            $table->boolean('tersedia')->default(true)->after('is_published');
        });
    }

    public function down(): void
    {
        Schema::table('mokas_listings', function (Blueprint $table) {
            $table->dropColumn('tersedia');
        });
    }
};
