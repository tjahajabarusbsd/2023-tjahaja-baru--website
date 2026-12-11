<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Feature gate modul Kuliner (`feature:theta_kuliner`).
 * Dipakai agar modul bisa dimatikan tanpa rilis aplikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('feature_statuses')->insertOrIgnore([
            'key' => 'theta_kuliner',
            'label' => 'Kuliner THETA',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('feature_statuses')->where('key', 'theta_kuliner')->delete();
    }
};
