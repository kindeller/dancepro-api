<?php

use App\Features\Website\Services\WebsiteCrewContent;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(WebsiteCrewContent::class)->apply();
    }

    public function down(): void
    {
        app(WebsiteCrewContent::class)->rollback();
    }
};
