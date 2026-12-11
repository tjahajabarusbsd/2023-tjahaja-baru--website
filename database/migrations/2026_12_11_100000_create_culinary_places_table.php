<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Katalog rumah makan / tempat kuliner.
 *
 * Sumber data: admin (kurasi Tim Konten) dan usulan pengguna
 * (source = user, is_verified = false sampai admin menyetujui).
 * Koordinat boleh null: jarak ke pengguna dikosongkan, dan tempat
 * tidak ikut filter radius sampai titiknya dilengkapi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('culinary_places', function (Blueprint $table) {
            $table->id();

            // Penanda Mitra Grup (Kinol, Hawker, dst). Tidak menambah bobot peringkat.
            $table->foreignId('merchant_id')->nullable()
                ->constrained('merchants')->nullOnDelete();

            $table->string('name', 150);
            $table->string('type', 40); // kafe, resto_padang, ... lihat config/culinary.php
            $table->text('address')->nullable();
            $table->string('kota', 80)->nullable();

            // Lokasi peta
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('maps_url', 255)->nullable();
            $table->string('map_ref', 80)->nullable();

            $table->string('phone', 30)->nullable();
            $table->json('opening_hours')->nullable();
            $table->unsignedTinyInteger('price_level')->nullable(); // 1 murah - 3 premium

            $table->boolean('is_active')->default(true);
            $table->boolean('is_verified')->default(false);
            $table->string('source', 10)->default('admin'); // admin | user
            $table->foreignId('created_by_user_id')->nullable()
                ->constrained('user_publics')->nullOnDelete();

            // Cache agregat dari ulasan berstatus approved
            $table->decimal('rating_design', 3, 2)->nullable();
            $table->decimal('rating_service', 3, 2)->nullable();
            $table->decimal('rating_price', 3, 2)->nullable();
            $table->decimal('rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('review_count')->default(0);
            $table->unsignedInteger('menu_count')->default(0);
            $table->timestamp('last_review_at')->nullable();

            $table->timestamps();

            $table->index(['is_active', 'type']);
            $table->index(['latitude', 'longitude']);
            $table->index('kota');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('culinary_places');
    }
};
