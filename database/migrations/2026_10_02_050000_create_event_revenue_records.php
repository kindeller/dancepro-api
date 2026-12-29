<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_revenue_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 20);
            $table->uuid('event_uuid');
            $table->decimal('days', 6, 2)->nullable();
            $table->unsignedInteger('target_per_day_cents')->default(200000);
            $table->unsignedInteger('routines')->nullable();
            $table->unsignedBigInteger('crew_wages_cents')->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['kind', 'event_uuid']);
        });
        Schema::create('event_revenue_expenses', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('kind', 20);
            $table->uuid('event_uuid');
            $table->string('category', 30);
            $table->string('description');
            $table->unsignedBigInteger('amount_cents');
            $table->date('expense_date');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();
            $table->index(['kind', 'event_uuid']);
        });
        Schema::create('event_revenue_changes', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 20);
            $table->uuid('event_uuid');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 30);
            $table->json('details');
            $table->timestamp('created_at');
            $table->index(['kind', 'event_uuid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_revenue_changes');
        Schema::dropIfExists('event_revenue_expenses');
        Schema::dropIfExists('event_revenue_settings');
    }
};
