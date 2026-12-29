<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['approval_link_email', 'director_corrections'] as $key) {
            $template = DB::table('concert_tracker_email_templates')->where('task_key', $key)->first();
            if (! $template) {
                continue;
            }
            $body = str_replace([
                'The code appears in your Studio Hub after release, ready for you to share with your dancers and families.',
                'Then share the video access code from your Studio Hub with your dancers and families.',
            ], [
                'DancePro will provide an email template for you to send to your dancers and families, including their video access code.',
                'Then use the email template provided by DancePro to send access instructions to your dancers and families.',
            ], $template->body);
            if ($body !== $template->body) {
                DB::table('concert_tracker_email_templates')->where('id', $template->id)->update(['body' => $body, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Retain editable wording and delivery history on rollback.
    }
};
