<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mokas_listings', function (Blueprint $table) {
            $table->unsignedBigInteger('km')->nullable()->after('tahun');
            $table->string('gambar')->nullable()->after('km');
        });
    }

    public function down(): void
    {
        Schema::table('mokas_listings', function (Blueprint $table) {
            $table->dropColumn(['km', 'gambar']);
        });
    }
};
