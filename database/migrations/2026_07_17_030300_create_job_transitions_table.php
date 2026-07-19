<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_transitions', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('job_sheet_id')->constrained()->cascadeOnDelete();
            $table->char('from_status', 2)->nullable();
            $table->char('to_status', 2);
            $table->string('event', 64);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->dateTime('occurred_at');

            $table->index(['job_sheet_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_transitions');
    }
};
