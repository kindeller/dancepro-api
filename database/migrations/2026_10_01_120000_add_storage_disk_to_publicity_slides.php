<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publicity_slides', function (Blueprint $table): void {
            // Null identifies existing local assets until a verified copy is made.
            $table->string('storage_disk')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('publicity_slides', fn (Blueprint $table) => $table->dropColumn('storage_disk'));
    }
};
