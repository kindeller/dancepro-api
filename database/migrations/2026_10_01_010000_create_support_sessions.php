<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->constrained('users');
            $table->foreignId('target_id')->constrained('users');
            $table->string('reason', 500);
            $table->timestamp('expires_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason')->nullable();
            $table->timestamps();
        });
        Schema::create('support_session_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_session_id')->constrained();
            $table->string('method', 10);
            $table->string('route');
            $table->json('resources')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_session_actions');
        Schema::dropIfExists('support_sessions');
    }
};
