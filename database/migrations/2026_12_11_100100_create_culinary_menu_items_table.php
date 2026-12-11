<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menu per tempat kuliner.
 *
 * `price` adalah harga terverifikasi terbaru dari struk yang sudah
 * disetujui admin. `name_key` adalah nama ternormalisasi untuk
 * mencegah menu ganda dan untuk peringkat per menu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('culinary_menu_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('place_id')->constrained('culinary_places')->cascadeOnDelete();

            $table->string('name', 150);
            $table->string('name_key', 150);

            $table->unsignedBigInteger('price')->nullable();
            $table->timestamp('price_verified_at')->nullable();

            $table->decimal('rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('review_count')->default(0);

            $table->string('photo_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_verified')->default(true);

            $table->timestamps();

            $table->unique(['place_id', 'name_key']);
            $table->index(['name_key', 'review_count']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('culinary_menu_items');
    }
};
