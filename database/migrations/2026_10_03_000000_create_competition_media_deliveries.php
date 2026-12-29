<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competition_media_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('scheduling_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sent_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('audience', 20);
            $table->string('email');
            $table->string('email_hash', 64);
            $table->string('subject');
            $table->json('metadata');
            $table->string('status', 20)->default('queued');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('expires_at');
            $table->text('error')->nullable();
            $table->timestamps();
            $table->unique(['scheduling_event_id', 'audience', 'email_hash'], 'competition_media_recipient_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competition_media_deliveries');
    }
};
