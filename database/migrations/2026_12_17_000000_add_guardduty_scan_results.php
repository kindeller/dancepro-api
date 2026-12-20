<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guardduty_scan_results', function (Blueprint $table): void {
            $table->char('object_hash', 64)->primary();
            $table->string('verdict', 32);
            $table->timestamp('received_at')->index();
        });
        Schema::table('direct_uploads', function (Blueprint $table): void {
            $table->text('guardduty_version')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('direct_uploads')->where('storage_key', 'like', 'incoming/%')->whereIn('status', ['uploading', 'complete'])->exists()) {
            throw new RuntimeException('Resolve GuardDuty intake uploads before rollback.');
        }
        Schema::table('direct_uploads', function (Blueprint $table): void {
            $table->dropColumn('guardduty_version');
        });
        Schema::dropIfExists('guardduty_scan_results');
    }
};
