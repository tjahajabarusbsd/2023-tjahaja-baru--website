<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rewards', function (Blueprint $table) {
            // Batas klaim per pengguna untuk satu reward. NULL = tanpa batas.
            $table->unsignedInteger('max_per_user')->nullable()->default(1)->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('rewards', function (Blueprint $table) {
            $table->dropColumn('max_per_user');
        });
    }
};
