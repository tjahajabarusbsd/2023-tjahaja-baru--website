<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `moderated_by` menunjuk akun admin Backpack (`users`), bukan `staffs`.
 * Sebelumnya FK ke `staffs` sehingga menyimpan moderator selalu gagal
 * (1452) dan pemberian Point ikut terhenti.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('culinary_reviews', function (Blueprint $table) {
            $table->dropForeign(['moderated_by']);
        });

        Schema::table('culinary_reviews', function (Blueprint $table) {
            $table->foreign('moderated_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('culinary_reviews', function (Blueprint $table) {
            $table->dropForeign(['moderated_by']);
        });

        Schema::table('culinary_reviews', function (Blueprint $table) {
            $table->foreign('moderated_by')
                ->references('id')
                ->on('staffs')
                ->nullOnDelete();
        });
    }
};
