<?php

namespace Tests\Feature\Deployment;

use App\Features\Deployment\Services\MigrationTarget;
use Illuminate\Database\Connection;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MigrationTargetTest extends TestCase
{
    private function connection(string $account, string $schema = 'dancepro', string $cipher = 'TLS', string $uuid = 'server-a'): Connection
    {
        $db = Mockery::mock(Connection::class);
        $db->shouldReceive('getDriverName')->andReturn('mysql');
        $db->shouldReceive('selectOne')->twice()->with(Mockery::type('string'), [], false)
            ->andReturn((object) ['account' => $account.'@host', 'db' => $schema, 'uuid' => $uuid], (object) ['Value' => $cipher]);

        return $db;
    }

    public function test_only_matching_servers_have_the_same_fingerprint(): void
    {
        $target = new MigrationTarget;
        $runtime = $target->fingerprint($this->connection('dancepro_app'), 'dancepro_app');
        $this->assertSame($runtime, $target->fingerprint($this->connection('dancepro_migrate'), 'dancepro_migrate'));
        $this->assertNotSame($runtime, $target->fingerprint($this->connection('dancepro_migrate', uuid: 'server-b'), 'dancepro_migrate'));
    }

    public function test_isolated_cli_fails_with_nonzero_status_on_invalid_connection(): void
    {
        $cache = sys_get_temp_dir().'/migration-test-'.bin2hex(random_bytes(8));
        mkdir($cache, 0700);

        try {
            $process = new Process([
                'env', '-i', 'APP_ENV=production', 'LOG_CHANNEL=stderr', 'DB_CONNECTION=sqlite', 'DB_DATABASE=:memory:',
                "APP_CONFIG_CACHE=$cache/config.php", "APP_PACKAGES_CACHE=$cache/packages.php",
                "APP_SERVICES_CACHE=$cache/services.php", "APP_ROUTES_CACHE=$cache/routes.php",
                "APP_EVENTS_CACHE=$cache/events.php", PHP_BINARY, base_path('scripts/migrate-production.php'),
                'check', str_repeat('0', 64),
            ]);
            $this->assertSame(1, $process->run());
            $this->assertStringContainsString('database verification failed', $process->getErrorOutput());
            $this->assertFileExists("$cache/packages.php");
            $this->assertFileExists("$cache/services.php");
            $this->assertFileDoesNotExist("$cache/config.php");
        } finally {
            (new Filesystem)->remove($cache);
        }
    }

    public static function unsafeConnections(): array
    {
        return [
            ['dancepro_app', 'dancepro', 'TLS'],
            ['dancepro_migrate', 'legacy', 'TLS'],
            ['dancepro_migrate', 'dancepro', ''],
        ];
    }

    #[DataProvider('unsafeConnections')]
    public function test_refuses_unsafe_migration_connections(string $account, string $schema, string $cipher): void
    {
        $this->expectException(RuntimeException::class);
        (new MigrationTarget)->fingerprint($this->connection($account, $schema, $cipher), 'dancepro_migrate');
    }
}
