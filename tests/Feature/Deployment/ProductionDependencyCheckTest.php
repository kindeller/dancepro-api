<?php

namespace Tests\Feature\Deployment;

use App\Features\Deployment\Services\ProductionDependencyCheck;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ProductionDependencyCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_dependencies_are_checked_without_leaving_a_storage_probe(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::fake('s3_competitions');
        Storage::fake('s3_concerts');
        Storage::fake('s3_concerts_legacy');
        config([
            'operations.filesystem_disk' => 'local',
            'uploads.public_disk' => 'public',
            'cache.default' => 'array',
            'mail.default' => 'log',
            'queue.default' => 'database',
            'concerts.playback.cloudfront.domain' => 'media.example.com',
            'concerts.playback.cloudfront.key_pair_id' => 'test-key-pair',
            'concerts.playback.cloudfront.private_key' => $this->privateKey(),
            'concerts.playback.cloudfront.cookie_domain' => '.example.com',
            'downloads.cloudfront.domain' => null,
            'downloads.cloudfront.key_pair_id' => null,
            'downloads.cloudfront.private_key' => null,
            'downloads.cloudfront.private_key_path' => null,
        ]);

        $checks = app(ProductionDependencyCheck::class)->run();

        $this->assertSame([
            'database',
            'cache',
            'private storage',
            'public upload storage',
            'competition media storage',
            'concert media storage',
            'legacy concert media storage',
            'concert signing',
            'mail transport',
            'queue',
        ], $checks);
        Storage::disk('local')->assertDirectoryEmpty('deployment-health');
        Storage::disk('public')->assertDirectoryEmpty('deployment-health');
    }

    public function test_private_dependencies_still_require_signing_and_normal_checks_require_cookies(): void
    {
        foreach (['local', 'public', 's3_competitions', 's3_concerts', 's3_concerts_legacy'] as $disk) {
            Storage::fake($disk);
        }
        config([
            'operations.filesystem_disk' => 'local',
            'uploads.public_disk' => 'public',
            'cache.default' => 'array',
            'mail.default' => 'array',
            'queue.default' => 'database',
            'services.google_maps.browser_key' => '',
            'services.google_maps.server_key' => '',
            'mobile.push.gateway_url' => '',
            'mobile.push.gateway_token' => '',
            'concerts.playback.cloudfront.domain' => 'media.example.com',
            'concerts.playback.cloudfront.key_pair_id' => 'test-key-pair',
            'concerts.playback.cloudfront.private_key' => $this->privateKey(),
            'concerts.playback.cloudfront.cookie_domain' => '',
            'downloads.cloudfront' => [],
        ]);

        $this->artisan('production:check-dependencies --private-test')
            ->expectsOutputToContain('concert URL signing only')
            ->expectsOutputToContain('in-memory mail only')
            ->assertSuccessful();

        $check = app(ProductionDependencyCheck::class);
        $this->assertThrows(fn () => $check->run(), RuntimeException::class, 'Concert CloudFront signing requires a cookie domain.');
        config(['concerts.playback.cloudfront.private_key' => 'invalid']);
        $this->assertThrows(fn () => $check->run(true), RuntimeException::class, 'Concert CloudFront signing private key is invalid or unreadable.');
        config(['mail.default' => 'smtp']);
        $this->assertThrows(fn () => $check->run(true), RuntimeException::class, 'Private testing requires MAIL_MAILER=array to prevent outbound email.');
    }

    public function test_s3_storage_health_probe_is_read_only(): void
    {
        $disk = \Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('directories')->once()->with('deployment-health-probe')->andReturn([]);
        $disk->shouldReceive('exists')->once()->with('deployment-health/read-access-probe')->andReturn(false);
        $disk->shouldNotReceive('put');
        $disk->shouldNotReceive('delete');
        Storage::set('s3', $disk);
        config(['filesystems.disks.s3.driver' => 's3']);
        $method = new \ReflectionMethod(ProductionDependencyCheck::class, 'checkStorageDisk');
        $method->invoke(app(ProductionDependencyCheck::class), 's3', 'Private storage');
    }

    public function test_invalid_concert_signing_key_fails_the_dependency_check(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::fake('s3_competitions');
        Storage::fake('s3_concerts');
        Storage::fake('s3_concerts_legacy');
        config([
            'operations.filesystem_disk' => 'local',
            'uploads.public_disk' => 'public',
            'cache.default' => 'array',
            'concerts.playback.cloudfront.domain' => 'media.example.com',
            'concerts.playback.cloudfront.key_pair_id' => 'test-key-pair',
            'concerts.playback.cloudfront.private_key' => 'not-a-private-key',
            'concerts.playback.cloudfront.cookie_domain' => '.example.com',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Concert CloudFront signing private key is invalid or unreadable.');

        app(ProductionDependencyCheck::class)->run();
    }

    public function test_health_endpoint_has_an_exact_machine_readable_success_response(): void
    {
        $this->getJson('/up')
            ->assertOk()
            ->assertExactJson(['status' => 'up']);
    }

    private function privateKey(): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $this->assertNotFalse($key);
        $this->assertTrue(openssl_pkey_export($key, $privateKey));

        return $privateKey;
    }
}
