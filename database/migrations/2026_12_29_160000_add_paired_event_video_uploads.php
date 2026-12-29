<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['concert', 'competition'] as $type) {
            Schema::table($type.'_video_batches', fn (Blueprint $table) => $table->char('paired_manifest', 64)->nullable());
            Schema::table($type.'_video_files', fn (Blueprint $table) => $table->json('paired_upload')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['concert', 'competition'] as $type) {
            Schema::table($type.'_video_files', fn (Blueprint $table) => $table->dropColumn('paired_upload'));
            Schema::table($type.'_video_batches', fn (Blueprint $table) => $table->dropColumn('paired_manifest'));
        }
    }
};
