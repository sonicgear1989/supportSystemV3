<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_attempts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('ip_address', 45);
            $table->string('attempted_username', 80);
            $table->string('failure_reason', 40);
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['ip_address', 'created_at']);
            $table->index(['attempted_username', 'created_at']);
        });

        Schema::create('login_ip_states', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('ip_address', 45)->unique();
            $table->unsignedSmallInteger('failure_count')->default(0);
            $table->timestamp('window_started_at')->nullable();
            $table->timestamp('alerted_at')->nullable();
            $table->timestamp('blocked_at')->nullable();
            $table->timestamp('blocked_until')->nullable()->index();
            $table->string('block_source', 20)->nullable();
            $table->text('block_reason')->nullable();
            $table->foreignId('blocked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('release_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_ip_states');
        Schema::dropIfExists('login_attempts');
    }
};
