<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_public_profiles', function (Blueprint $table) {
            $table->string('identity_status', 20)->default('belum')->after('jenis_kelamin');
            $table->timestamp('identity_verified_at')->nullable()->after('identity_status');
            $table->timestamp('identity_consent_at')->nullable()->after('identity_verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('user_public_profiles', function (Blueprint $table) {
            $table->dropColumn(['identity_status', 'identity_verified_at', 'identity_consent_at']);
        });
    }
};
