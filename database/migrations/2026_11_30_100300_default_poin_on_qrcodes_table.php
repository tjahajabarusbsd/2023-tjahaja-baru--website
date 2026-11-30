<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Kolom `poin` sudah ada sejak tabel qrcodes dibuat, tetapi tidak pernah
     * dipakai dan tidak punya nilai default. CRUD admin sekarang mengisi
     * kolom ini; beri default 0 agar QR lama dan QR tanpa Point tetap valid.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::table('qrcodes')->whereNull('poin')->update(['poin' => 0]);
            DB::statement('ALTER TABLE qrcodes MODIFY poin INT NOT NULL DEFAULT 0');
        }
    }

    public function down(): void
    {
        // Tidak dikembalikan: nilai default 0 aman untuk data lama.
    }
};
