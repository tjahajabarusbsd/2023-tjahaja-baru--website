<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Klub komunitas (fitur Komunitas, Fase A).
 *
 * Klub baru selalu `pending`. Hanya setelah super admin memverifikasi
 * (`status = verified`) klub tampil untuk publik dan boleh menerbitkan acara.
 * `proposed_officers` menampung calon ketua/sekretaris/bendahara beserta
 * nomor HP: pengurus yang belum punya akun tetap tercatat di sini, bukan
 * sebagai baris `club_members` tanpa akun.
 *
 * Kolom `rating_*`, `members_count`, dan `reviews_count` adalah cache agregat
 * yang dihitung ulang dari `club_members` dan `club_reviews`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clubs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('city', 80);

            // semua | maxi | classy | sport | daily | moped
            $table->string('focus', 20)->default('semua');

            // open = langsung gabung, approval = persetujuan admin klub
            $table->string('membership_mode', 12)->default('approval');
            $table->unsignedInteger('fee_monthly')->default(0);
            $table->string('bank_account', 120)->nullable();

            // warna blok inisial; null = diambil dari palet config
            $table->string('avatar_color', 7)->nullable();

            // pending | verified | rejected | suspended
            $table->string('status', 12)->default('pending');
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->string('reject_reason', 255)->nullable();

            $table->unsignedInteger('members_count')->default(0);
            $table->unsignedInteger('reviews_count')->default(0);
            $table->decimal('rating_overall', 3, 2)->nullable();
            $table->decimal('rating_org', 3, 2)->nullable();
            $table->decimal('rating_safety', 3, 2)->nullable();
            $table->decimal('rating_cost', 3, 2)->nullable();
            $table->decimal('rating_punctuality', 3, 2)->nullable();

            // [{role, name, phone, user_public_id}] maks 3 baris
            $table->json('proposed_officers')->nullable();

            $table->foreignId('created_by')->constrained('user_publics')->cascadeOnDelete();

            $table->timestamps();

            $table->index('status');
            $table->index(['status', 'city']);
            $table->index('focus');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clubs');
    }
};
