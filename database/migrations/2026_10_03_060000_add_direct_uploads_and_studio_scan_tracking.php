<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('studio_event_files', function (Blueprint $table): void {
            // Existing files retain their previous availability; they are not retrospectively marked clean.
            $table->string('upload_status')->default('complete')->index();
            $table->string('scan_status')->default('legacy')->index();
            $table->timestamp('scanned_at')->nullable();
            $table->text('scan_error')->nullable();
            $table->timestamp('uploaded_at')->nullable()->change();
        });
        Schema::create('direct_uploads', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('studio_event_file_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('replace_uuid')->nullable();
            $table->string('purpose');
            $table->text('target_path')->nullable();
            $table->string('target_method', 10)->nullable();
            $table->string('field')->nullable();
            $table->string('original_name');
            $table->string('content_type');
            $table->unsignedBigInteger('size_bytes');
            $table->string('checksum', 12);
            $table->string('disk');
            $table->text('storage_key');
            $table->text('provider_upload_id')->nullable();
            $table->string('status')->default('uploading')->index();
            $table->timestamp('expires_at')->index();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        if (DB::table('studio_event_files')->whereNull('uploaded_at')->orWhereNotIn('scan_status', ['clean', 'skipped', 'legacy'])->exists()) {
            throw new RuntimeException('Resolve pending or blocked studio submissions before rolling back their scan gates.');
        }
        Schema::dropIfExists('direct_uploads');
        Schema::table('studio_event_files', function (Blueprint $table): void {
            $table->dropColumn(['upload_status', 'scan_status', 'scanned_at', 'scan_error']);
            $table->timestamp('uploaded_at')->nullable(false)->change();
        });
    }
};
