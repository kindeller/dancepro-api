<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_mobile_media_saves', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_asset_id')->constrained()->cascadeOnDelete();
            $table->foreignId('concert_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('order_media_entitlement_id')->nullable()->constrained()->cascadeOnDelete();
            $table->uuid('idempotency_key');
            $table->string('version', 64);
            $table->string('checksum_sha256', 44);
            $table->unsignedBigInteger('size_bytes');
            $table->timestamp('authorized_at');
            $table->timestamps();
            $table->unique(['user_id', 'idempotency_key'], 'mobile_media_save_operation_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_mobile_media_saves');
    }
};
