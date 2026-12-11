<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rincian menu di dalam satu ulasan (maks. 5 menu per struk).
 * `menu_item_id` null bila menu diketik manual atau masih menunggu verifikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('culinary_review_menus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained('culinary_reviews')->cascadeOnDelete();
            $table->foreignId('menu_item_id')->nullable()
                ->constrained('culinary_menu_items')->nullOnDelete();

            $table->string('menu_name', 150);
            $table->string('menu_name_key', 150);

            $table->unsignedBigInteger('price')->nullable(); // harga di struk
            $table->unsignedTinyInteger('rating');            // 1-5, wajib
            $table->string('photo_path')->nullable();         // foto makanan (publik)
            $table->boolean('price_changed')->default(false);
            $table->unsignedInteger('points')->default(0);    // rincian poin, audit

            $table->timestamps();

            $table->unique(['review_id', 'menu_name_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('culinary_review_menus');
    }
};
