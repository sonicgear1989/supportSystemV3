<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_case_links', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->foreignId('job_sheet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_record_id')->constrained('case_records')->restrictOnDelete();
            $table->char('previous_status', 2);
            $table->foreignId('linked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('linked_at');
            $table->foreignId('unlinked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('unlinked_at')->nullable();
            $table->timestamps();

            $table->unique(['job_sheet_id', 'case_record_id']);
            $table->index(['job_sheet_id', 'unlinked_at']);
            $table->index(['case_record_id', 'unlinked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_case_links');
    }
};
