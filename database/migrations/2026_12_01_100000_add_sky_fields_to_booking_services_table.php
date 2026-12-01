<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_services', function (Blueprint $table) {
            $table->string('type')->default('dealer')->after('status');
            $table->decimal('visit_fee', 12, 2)->nullable()->after('type');
            $table->decimal('location_lat', 10, 7)->nullable()->after('visit_fee');
            $table->decimal('location_lng', 10, 7)->nullable()->after('location_lat');
            $table->text('address')->nullable()->after('location_lng');
            $table->string('address_note')->nullable()->after('address');
            $table->decimal('distance_km', 8, 2)->nullable()->after('address_note');
        });

        // SKY tidak selalu punya dealer (mekanik datang ke rumah).
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE booking_services MODIFY dealer_id BIGINT UNSIGNED NULL');
        }
    }

    public function down(): void
    {
        Schema::table('booking_services', function (Blueprint $table) {
            $table->dropColumn([
                'type',
                'visit_fee',
                'location_lat',
                'location_lng',
                'address',
                'address_note',
                'distance_km',
            ]);
        });
    }
};
