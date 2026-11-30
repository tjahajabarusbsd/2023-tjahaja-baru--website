<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_checkins', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('user_public_id');
            $table->date('checkin_date');
            $table->integer('points')->default(0);
            $table->unsignedBigInteger('point_transaction_id')->nullable();

            $table->timestamps();

            // Satu akun hanya bisa check-in sekali per tanggal.
            $table->unique(['user_public_id', 'checkin_date']);

            $table->foreign('user_public_id')
                ->references('id')->on('user_publics')
                ->onDelete('cascade');

            $table->foreign('point_transaction_id')
                ->references('id')->on('point_transactions')
                ->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_checkins');
    }
};
