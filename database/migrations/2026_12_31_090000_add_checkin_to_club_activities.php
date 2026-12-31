<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('club_activities', function (Blueprint $table) {
            $table->string('checkin_token', 64)->nullable()->unique()->after('status');
        });

        // Backfill token untuk acara klub yang sudah ada.
        DB::table('club_activities')
            ->whereNull('checkin_token')
            ->orderBy('id')
            ->pluck('id')
            ->each(function ($id) {
                DB::table('club_activities')
                    ->where('id', $id)
                    ->update(['checkin_token' => 'CLUB-' . Str::uuid()->toString()]);
            });

        Schema::table('club_activity_participants', function (Blueprint $table) {
            $table->timestamp('checked_in_at')->nullable()->after('reviewed_at');
            $table->index(['club_activity_id', 'checked_in_at']);
        });
    }

    public function down(): void
    {
        Schema::table('club_activity_participants', function (Blueprint $table) {
            $table->dropIndex(['club_activity_id', 'checked_in_at']);
            $table->dropColumn('checked_in_at');
        });

        Schema::table('club_activities', function (Blueprint $table) {
            $table->dropUnique(['checkin_token']);
            $table->dropColumn('checkin_token');
        });
    }
};
