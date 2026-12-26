<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menambah progres langkah pengajuan Dana Tunai (1..5) untuk bar step di
 * PWA serta jejak waktu perubahan status terakhir. Baris lama diisi dari
 * status yang sudah ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bpr_credit_applications', function (Blueprint $table) {
            $table->unsignedTinyInteger('progress_step')->default(1)->after('status');
            $table->timestamp('status_updated_at')->nullable()->after('progress_step');
        });

        $map = [
            'submitted' => 1,
            'contacted' => 2,
            'surveyed' => 3,
            'approved' => 4,
            'disbursed' => 5,
            'rejected' => 1,
        ];

        foreach ($map as $status => $step) {
            DB::table('bpr_credit_applications')
                ->where('status', $status)
                ->update(['progress_step' => $step]);
        }

        DB::table('bpr_credit_applications')
            ->whereNull('status_updated_at')
            ->update(['status_updated_at' => DB::raw('COALESCE(updated_at, submitted_at, created_at)')]);
    }

    public function down(): void
    {
        Schema::table('bpr_credit_applications', function (Blueprint $table) {
            $table->dropColumn(['progress_step', 'status_updated_at']);
        });
    }
};
