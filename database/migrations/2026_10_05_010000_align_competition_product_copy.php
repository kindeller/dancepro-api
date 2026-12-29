<?php

use App\Features\Website\Services\WebsiteReviewUpdates;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(WebsiteReviewUpdates::class)->apply(resource: 'content/website-launch-review-2026-10-05.json');
    }

    public function down(): void
    {
        app(WebsiteReviewUpdates::class)->apply(revert: true, resource: 'content/website-launch-review-2026-10-05.json');
    }
};
