<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_deals', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('discount_text')->nullable();
            $table->text('terms')->nullable();
            $table->string('image')->nullable();
            $table->foreignId('merchant_id')->nullable()->constrained('merchants')->nullOnDelete();
            $table->string('audience', 20)->default('umum');
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('aktif')->default(false);
            $table->integer('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['aktif', 'audience', 'start_date', 'end_date'], 'daily_deals_active_audience_period_idx');
        });

        Schema::create('daily_deal_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('display_limit')->default(3);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('daily_deal_settings')->insert([
            'display_limit' => 3,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_deal_settings');
        Schema::dropIfExists('daily_deals');
    }
};
