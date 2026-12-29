<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $slug = 'guide-studio-review-guide';
        $article = DB::table('customer_help_articles')->where('slug', $slug)->first();
        // Update only the supplied standard wording; preserve custom copy and drafts.
        if (! $article || $article->draft !== null || hash('sha256', $article->body) !== '0e15c0ab512c1b05efa04a877a0a32ac2399c65c5edd6d72283d6efdcfd6c8a6') {
            return;
        }
        $content = collect(json_decode(file_get_contents(resource_path('content/website-customer-guides.json')), true, flags: JSON_THROW_ON_ERROR))->firstWhere('slug', $slug);
        DB::table('customer_help_articles')->where('id', $article->id)->update(['body' => $content['body'], 'keywords' => $content['keywords'], 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Retain current help wording and editorial changes.
    }
};
