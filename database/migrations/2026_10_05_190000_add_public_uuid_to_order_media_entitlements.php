<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_media_entitlements', fn (Blueprint $table) => $table->uuid('uuid')->nullable()->unique());
        DB::table('order_media_entitlements')->select('id')->orderBy('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('order_media_entitlements')->where('id', $row->id)->update(['uuid' => (string) Str::uuid()]);
            }
        });
        Schema::table('order_media_entitlements', fn (Blueprint $table) => $table->uuid('uuid')->nullable(false)->change());
    }

    public function down(): void
    {
        Schema::table('order_media_entitlements', function (Blueprint $table): void {
            $table->dropUnique(['uuid']);
            $table->dropColumn('uuid');
        });
    }
};
