<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_records', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->string('case_number', 32)->unique();
            $table->string('document_number', 64)->nullable()->index();
            $table->string('title', 180);
            $table->timestamp('reported_at')->index();

            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_name', 180);
            $table->string('contact_name', 180)->nullable();
            $table->text('address')->nullable();
            $table->string('email', 320)->nullable();
            $table->string('phone', 80)->nullable();
            $table->boolean('customer_visible')->default(true);

            $table->string('priority', 2)->default('N')->index();
            $table->string('status', 2)->default('OP')->index();
            $table->text('description');
            $table->foreignId('handler_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('closed_at')->nullable()->index();
            $table->unsignedInteger('lock_version')->default(1);

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['handler_id', 'status', 'reported_at']);
            $table->index(['customer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_records');
    }
};
