<?php

use App\Features\Website\Services\MyGalleryReferences;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(MyGalleryReferences::class)->apply();
    }

    public function down(): void
    {
        app(MyGalleryReferences::class)->apply(revert: true);
    }
};
