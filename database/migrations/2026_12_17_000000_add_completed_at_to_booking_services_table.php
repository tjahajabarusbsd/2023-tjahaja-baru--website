<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Waktu aktual servis selesai. Dipakai untuk menilai ketepatan waktu
     * (dibandingkan dengan tanggal booking) tanpa bergantung pada updated_at.
     */
    public function up(): void
    {
        Schema::table('booking_services', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->after('points_awarded_at');
        });
    }

    public function down(): void
    {
        Schema::table('booking_services', function (Blueprint $table) {
            $table->dropColumn('completed_at');
        });
    }
};
