<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mokas_listings', function (Blueprint $table) {
            // Merek dipisah dari nama model, mis. brand = HONDA, nama = BEAT SPORTY CBS.
            $table->string('brand', 50)->nullable()->after('external_id');
        });
    }

    public function down(): void
    {
        Schema::table('mokas_listings', function (Blueprint $table) {
            $table->dropColumn('brand');
        });
    }
};
