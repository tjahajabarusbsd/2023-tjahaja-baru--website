<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * T8.1 Komunitas Lanjutan — jejak pembatalan acara klub (alasan, waktu,
 * pelaku pengurus atau admin Backpack) dan jejak admin yang memeriksa peserta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('club_activities', function (Blueprint $table) {
            $table->string('cancel_reason', 255)->nullable()->after('status');
            $table->timestamp('cancelled_at')->nullable()->after('cancel_reason');
            $table->foreignId('cancelled_by')->nullable()->after('cancelled_at')
                ->constrained('user_publics')->nullOnDelete();
            $table->foreignId('cancelled_by_admin')->nullable()->after('cancelled_by')
                ->constrained('users')->nullOnDelete();
        });

        Schema::table('club_activity_participants', function (Blueprint $table) {
            $table->foreignId('reviewed_by_admin')->nullable()->after('reviewed_by')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('club_activity_participants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by_admin');
        });

        Schema::table('club_activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by_admin');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['cancel_reason', 'cancelled_at']);
        });
    }
};
