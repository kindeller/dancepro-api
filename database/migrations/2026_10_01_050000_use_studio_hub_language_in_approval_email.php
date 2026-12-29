<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $template = DB::table('concert_tracker_email_templates')->where('task_key', 'approval_link_email')->first();
        if (! $template) {
            return;
        }
        $body = str_replace('Sign in to your studio owner/director account, then watch every item.',
            'Open your Studio Hub, then watch every item.', $template->body);
        if ($body !== $template->body) {
            DB::table('concert_tracker_email_templates')->where('id', $template->id)->update(['body' => $body, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Retain editable Studio Hub wording on rollback.
    }
};
