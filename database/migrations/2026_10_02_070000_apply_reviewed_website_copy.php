<?php

use App\Features\Website\Services\WebsiteReviewUpdates;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(WebsiteReviewUpdates::class)->apply();
    }

    public function down(): void
    {
        app(WebsiteReviewUpdates::class)->apply(revert: true);
    }
};
