<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programme_photo_files', function (Blueprint $table): void {
            $table->string('direct_upload_disk')->nullable();
            $table->text('direct_upload_key')->nullable();
            $table->timestamp('direct_upload_expires_at')->nullable();
            $table->string('direct_upload_status')->nullable()->index();
            $table->text('direct_upload_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('programme_photo_files', function (Blueprint $table): void {
            $table->dropColumn(['direct_upload_disk', 'direct_upload_key', 'direct_upload_expires_at', 'direct_upload_status', 'direct_upload_error']);
        });
    }
};
