<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prepared_photo_packages', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('programme_photo_file_id')->constrained()->cascadeOnDelete();
            $table->string('original_sha256', 64)->index();
            $table->string('profile', 64);
            $table->string('cover_fingerprint');
            $table->json('variants');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->unique(['programme_photo_file_id', 'profile'], 'prepared_photo_profile_unique');
        });
    }

    public function down(): void
    {
        // Only preparation metadata is removed; private originals/derivatives are retained.
        Schema::dropIfExists('prepared_photo_packages');
    }
};
