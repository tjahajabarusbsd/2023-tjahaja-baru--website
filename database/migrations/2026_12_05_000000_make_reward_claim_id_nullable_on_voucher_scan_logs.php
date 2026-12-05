<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Scan voucher yang tidak ditemukan tidak punya reward_claim_id.
        // Tanpa nullable, kasir mendapat error 500 saat memindai kode asing.
        DB::statement('ALTER TABLE `voucher_scan_logs` MODIFY `reward_claim_id` BIGINT UNSIGNED NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `voucher_scan_logs` MODIFY `reward_claim_id` BIGINT UNSIGNED NOT NULL');
    }
};
