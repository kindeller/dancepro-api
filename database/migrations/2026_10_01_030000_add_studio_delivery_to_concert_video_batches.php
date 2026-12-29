<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('concert_video_batches', function (Blueprint $table): void {
            $table->json('studio_delivery')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('concert_video_batches', function (Blueprint $table): void {
            $table->dropColumn('studio_delivery');
        });
    }
};
