<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $template = DB::table('concert_tracker_email_templates')->where('task_key', 'director_corrections')->first();
        if (! $template) {
            return;
        }
        $subject = $template->subject === 'Please review the updated {{ event_name }} concert video'
            ? 'Your {{ event_name }} concert video is ready to release' : $template->subject;
        $body = str_replace([
            '[REVIEW UPDATED CONCERT]({{ review_url }})',
            'Please check the concert again. If you need any further changes, add them on the review page. When everything is correct, click **Release concert video** and share the video access code from your Studio Hub with your dancers and families.',
        ], [
            '[OPEN UPDATED CONCERT & RELEASE]({{ review_url }})',
            'Your updated concert video is now ready for you to release. Open the updated concert using the link above and click **Release concert video**. Then share the video access code from your Studio Hub with your dancers and families.',
        ], $template->body);
        DB::table('concert_tracker_email_templates')->where('id', $template->id)
            ->update(['subject' => $subject, 'body' => $body, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Retain editable wording and email history on rollback.
    }
};
