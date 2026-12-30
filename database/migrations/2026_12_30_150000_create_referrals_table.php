<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_id')->constrained('user_publics')->cascadeOnDelete();
            $table->foreignId('referee_id')->constrained('user_publics')->cascadeOnDelete();
            $table->string('code', 20);
            // account (teman daftar akun baru) | stu (teman beli motor)
            $table->string('type', 10)->default('account');
            // pending | qualified | rewarded | void
            $table->string('status', 20)->default('pending');
            $table->timestamp('qualified_at')->nullable();
            $table->timestamp('rewarded_at')->nullable();
            $table->timestamps();

            $table->unique(['referrer_id', 'referee_id', 'type'], 'referrals_pair_type_unique');
            $table->index(['referee_id', 'status']);
            $table->index(['referrer_id', 'type', 'status']);
            $table->index('code');
        });

        Schema::table('user_publics', function (Blueprint $table) {
            $table->string('referral_code', 20)->nullable()->unique()->after('phone_number');
            $table->string('pending_referral_code', 20)->nullable()->after('referral_code');
        });
    }

    public function down(): void
    {
        Schema::table('user_publics', function (Blueprint $table) {
            $table->dropUnique(['referral_code']);
            $table->dropColumn(['referral_code', 'pending_referral_code']);
        });

        Schema::dropIfExists('referrals');
    }
};
