<?php

use App\Features\Deployment\Services\MigrationTarget;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Input\ArgvInput;

if (PHP_SAPI !== 'cli' || $argc !== 3 || ! in_array($argv[1], ['check', 'apply'], true)) {
    exit(1);
}

define('LARAVEL_START', microtime(true));
require __DIR__.'/../vendor/autoload.php';

try {
    $app = require __DIR__.'/../bootstrap/app.php';
    $app->useEnvironmentPath('/etc/dancepro-migrations');
    $app->make(Kernel::class)->bootstrap();

    $target = $app->make(MigrationTarget::class)->fingerprint(DB::connection(), 'dancepro_migrate');
    if (! hash_equals($argv[2], $target)) {
        fwrite(STDERR, "Migration and application databases differ.\n");
        exit(1);
    }

    if ($argv[1] === 'check') {
        echo "Migration connection matches the application database.\n";
        exit(0);
    }

    exit($app->handleCommand(new ArgvInput(['artisan', 'migrate', '--force', '--no-interaction'])));
} catch (Throwable) {
    fwrite(STDERR, "Migration startup or database verification failed. Check the deployment profile, TLS and account.\n");
    exit(1);
}
