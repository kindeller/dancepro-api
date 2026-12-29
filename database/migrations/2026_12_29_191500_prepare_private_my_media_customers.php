<?php

use App\Features\Customers\Jobs\ProvisionPrivateTestCustomers;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // The V3 migration profile has database settings only. The restarted
        // worker checks the actual site's private-test settings before writing.
        if (app()->environment('production') && app()->environmentPath() === '/etc/dancepro-migrations'
            && now('UTC')->lt('2027-01-05 00:00:00')) {
            ProvisionPrivateTestCustomers::dispatch()->onConnection('database')->onQueue('default');
        }
    }

    public function down(): void
    {
        // Never remove customer records or their subsequent activity on rollback.
    }
};
