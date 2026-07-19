<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_sheets', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->string('job_number', 32)->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('engineer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_name');
            $table->string('contact_name')->nullable();
            $table->text('address')->nullable();
            $table->string('email', 320)->nullable();
            $table->string('phone', 64)->nullable();
            $table->dateTime('service_at')->nullable();
            $table->char('service_type', 1);
            $table->char('status', 2)->default('D');
            $table->text('remarks')->nullable();
            $table->unsignedInteger('actual_minutes')->default(0);
            $table->unsignedInteger('billable_minutes')->default(0);
            $table->unsignedInteger('discount_minutes')->default(0);
            $table->text('discount_reason')->nullable();
            $table->dateTime('acceptance_requested_at')->nullable();
            $table->foreignId('acceptance_requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('accepted_at')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'service_at']);
            $table->index(['engineer_id', 'status']);
            $table->index(['customer_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_sheets');
    }
};
