<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_activities', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->foreignId('case_id')->constrained('case_records')->cascadeOnDelete();
            $table->string('type', 24);
            $table->string('audience', 16);
            $table->text('body');
            $table->boolean('is_important')->default(false);
            $table->boolean('is_system')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['case_id', 'created_at']);
            $table->index(['case_id', 'is_important']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_activities');
    }
};
