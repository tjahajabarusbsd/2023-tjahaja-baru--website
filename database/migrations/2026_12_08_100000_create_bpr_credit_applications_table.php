<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bpr_credit_applications', function (Blueprint $table) {
            $table->id();
            $table->string('application_no')->unique();
            $table->foreignId('user_public_id')->constrained('user_publics')->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->unsignedTinyInteger('tenor');
            $table->decimal('monthly_installment', 15, 2);
            $table->decimal('admin_fee', 15, 2);
            $table->string('collateral_type', 20);
            $table->json('documents')->nullable();
            $table->string('status', 30)->default('submitted');
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedBigInteger('handled_by')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_public_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bpr_credit_applications');
    }
};
