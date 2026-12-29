<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_access_code_failures', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('scope', 24);
            $table->uuid('event_uuid')->nullable();
            $table->uuid('studio_uuid')->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->text('entered_code');
            $table->text('reason')->nullable();
            $table->timestamp('occurred_at')->index();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_access_code_failures');
    }
};
