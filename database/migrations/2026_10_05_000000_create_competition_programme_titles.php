<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competition_programme_titles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('programme_id')->constrained()->cascadeOnDelete();
            $table->uuid('node_uuid');
            $table->string('title', 500);
            $table->json('previous_titles');
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['programme_id', 'node_uuid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competition_programme_titles');
    }
};
