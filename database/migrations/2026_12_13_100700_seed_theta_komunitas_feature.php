<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Feature gate modul Komunitas (`feature:theta_komunitas`).
 * Dipakai agar endpoint tulis bisa dimatikan tanpa rilis aplikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('feature_statuses')->insertOrIgnore([
            'key' => 'theta_komunitas',
            'label' => 'Komunitas THETA',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('feature_statuses')->where('key', 'theta_komunitas')->delete();
    }
};
