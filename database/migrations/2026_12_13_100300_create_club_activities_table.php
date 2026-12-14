<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Acara klub: touring dan event (Fase B memakainya).
 *
 * Event resmi Tjahaja Baru TIDAK disimpan di sini — ia tetap di tabel
 * `events` (check-in QR + poin). Tabel ini hanya untuk acara yang dibuat
 * admin klub terverifikasi.
 *
 * `fee > 0` memaksa `registration_mode = approval`, wajib rekening,
 * rincian penggunaan, dan kebijakan pengembalian dana (divalidasi service).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained('clubs')->cascadeOnDelete();

            // tour | event
            $table->string('kind', 10);

            // touring: rute
            $table->string('route_name', 120)->nullable();
            $table->unsignedSmallInteger('route_distance_km')->nullable();
            $table->json('route_stops')->nullable();
            $table->string('custom_route', 120)->nullable();

            // event: nama & lokasi
            $table->string('title', 120)->nullable();
            $table->string('location', 120)->nullable();

            $table->date('start_date');
            $table->date('end_date');
            $table->string('meet_time', 5)->default('07.00');

            $table->unsignedSmallInteger('quota')->default(20);
            $table->unsignedInteger('fee')->default(0);

            // open | approval
            $table->string('registration_mode', 12)->default('open');
            $table->string('bank_account', 120)->nullable();
            $table->string('bank_holder', 120)->nullable();
            $table->string('fee_usage', 255)->nullable();

            // full | cancel_50 | none
            $table->string('refund_policy', 20)->nullable();

            // published | cancelled
            $table->string('status', 12)->default('published');

            // cache jumlah peserta aktif
            $table->unsignedSmallInteger('participants_count')->default(0);

            $table->foreignId('created_by')->constrained('user_publics')->cascadeOnDelete();

            $table->timestamps();

            $table->index(['club_id', 'start_date']);
            $table->index(['kind', 'start_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_activities');
    }
};
