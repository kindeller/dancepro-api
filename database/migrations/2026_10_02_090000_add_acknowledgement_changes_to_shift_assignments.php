<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scheduling_shift_assignments', function (Blueprint $table): void {
            $table->json('acknowledgement_changes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('scheduling_shift_assignments', function (Blueprint $table): void {
            $table->dropColumn('acknowledgement_changes');
        });
    }
};
