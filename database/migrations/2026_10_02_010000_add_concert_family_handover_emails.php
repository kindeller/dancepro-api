<?php

use App\Features\Tracking\Support\ConcertFamilyHandoverContent;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('concert_tracker_email_deliveries', function (Blueprint $table): void {
            if (! Schema::hasColumn('concert_tracker_email_deliveries', 'initial_approval_delivery_id')) {
                $table->unsignedBigInteger('initial_approval_delivery_id')->nullable()->unique('concert_handover_approval_unique');
            }
            $table->foreign('initial_approval_delivery_id', 'concert_handover_approval_foreign')
                ->references('id')->on('concert_tracker_email_deliveries')->restrictOnDelete();
        });
        DB::table('concert_tracker_email_templates')->insertOrIgnore([
            'uuid' => (string) Str::uuid(), 'task_key' => 'family_handover_email',
            'name' => 'Released concert information for families', 'subject' => ConcertFamilyHandoverContent::SUBJECT,
            'body' => ConcertFamilyHandoverContent::BODY, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('concert_tracker_email_deliveries', function (Blueprint $table): void {
            $table->dropForeign('concert_handover_approval_foreign');
            $table->dropUnique('concert_handover_approval_unique');
            $table->dropColumn('initial_approval_delivery_id');
        });
        // Keep the editable template and historical messages on rollback.
    }
};
