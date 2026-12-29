<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('mobile_push_devices', 'audience')) {
            Schema::table('mobile_push_devices', fn (Blueprint $table) => $table->string('audience', 20)->default('crew'));
        }
        if (! Schema::hasIndex('mobile_push_devices', 'mobile_push_device_app_unique')) {
            Schema::table('mobile_push_devices', fn (Blueprint $table) => $table->unique(['user_id', 'installation_id', 'audience'], 'mobile_push_device_app_unique'));
        }
        if (Schema::hasIndex('mobile_push_devices', 'mobile_push_devices_user_id_installation_id_unique')) {
            Schema::table('mobile_push_devices', fn (Blueprint $table) => $table->dropUnique(['user_id', 'installation_id']));
        }
    }

    public function down(): void
    {
        if (DB::table('mobile_push_devices')->select('user_id', 'installation_id')->groupBy('user_id', 'installation_id')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('App-specific installations overlap. Resolve these registrations before removing app scoping.');
        }
        Schema::table('mobile_push_devices', function (Blueprint $table): void {
            $table->unique(['user_id', 'installation_id']);
        });
        Schema::table('mobile_push_devices', function (Blueprint $table): void {
            $table->dropUnique('mobile_push_device_app_unique');
            $table->dropColumn('audience');
        });
    }
};
