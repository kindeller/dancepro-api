<?php

namespace Tests\Feature\Deployment;

use App\Features\Deployment\Services\MediaRuntimeCapabilities;
use Mockery;
use Tests\TestCase;

class ProductionEnvironmentValidationTest extends TestCase
{
    public function test_unsafe_production_configuration_is_rejected(): void
    {
        $this->app['env'] = 'production';
        config([
            'app.debug' => true,
            'app.key' => null,
            'app.url' => 'http://localhost',
            'security.two_factor.enabled' => false,
            'security.two_factor.enforced' => false,
            'sanctum.expiration' => null,
            'security.mobile_token_expiration' => null,
            'session.secure' => false,
            'session.encrypt' => false,
            'session.driver' => 'array',
            'database.default' => 'sqlite',
            'cache.default' => 'array',
            'queue.default' => 'sync',
            'mail.default' => 'log',
            'mail.from.address' => 'hello@example.com',
            'logging.default' => 'single',
            'logging.channels.single.level' => 'debug',
        ]);

        $this->artisan('production:validate')
            ->expectsOutputToContain('APP_DEBUG must be false.')
            ->expectsOutputToContain('APP_URL must be the public HTTPS application URL.')
            ->expectsOutputToContain('TWO_FACTOR_ENFORCED must be true.')
            ->expectsOutputToContain('SANCTUM_EXPIRATION must be between 1 and 43200 minutes.')
            ->expectsOutputToContain('MOBILE_TOKEN_EXPIRATION must be between 1 and 43200 minutes.')
            ->expectsOutputToContain('MAIL_MAILER must use a real outbound mail transport.')
            ->assertFailed();
    }

    public function test_missing_media_runtime_capabilities_block_production_validation(): void
    {
        $this->setSecureProductionConfiguration();
        $runtime = Mockery::mock(MediaRuntimeCapabilities::class);
        $runtime->shouldReceive('errors')->once()->andReturn(['The PHP runtime requires ZipArchive for gallery downloads.']);
        $this->app->instance(MediaRuntimeCapabilities::class, $runtime);

        $this->artisan('production:validate')
            ->expectsOutputToContain('The PHP runtime requires ZipArchive for gallery downloads.')
            ->assertFailed();
    }

    public function test_secure_complete_production_configuration_passes(): void
    {
        $this->setSecureProductionConfiguration();

        $this->artisan('production:validate')
            ->expectsOutput('Production environment validation passed.')
            ->assertSuccessful();
    }

    public function test_stale_vite_hot_file_is_rejected(): void
    {
        $this->setSecureProductionConfiguration();
        $hotFile = tempnam(sys_get_temp_dir(), 'dancepro-vite-hot-');
        $this->assertNotFalse($hotFile);
        config()->set('deployment.vite_hot_file', $hotFile);

        try {
            $this->artisan('production:validate')
                ->expectsOutputToContain('The Vite hot file must not exist in production.')
                ->assertFailed();
        } finally {
            unlink($hotFile);
        }
    }

    public function test_rds_backups_do_not_require_a_logical_backup_disk_or_schedule(): void
    {
        $this->setSecureProductionConfiguration();
        config([
            'backups.database.provider' => 'rds',
            'backups.database.enabled' => false,
            'backups.database.disk' => null,
            'backups.database.retention_days' => 0,
            'backups.database.schedule_time' => '',
        ]);

        $this->artisan('production:validate')->assertSuccessful();
    }

    public function test_backup_provider_must_be_explicit_and_compatible(): void
    {
        $this->setSecureProductionConfiguration();
        config(['backups.database.provider' => 'none']);
        $this->artisan('production:validate')
            ->expectsOutputToContain('DATABASE_BACKUP_PROVIDER must be application or rds.')
            ->assertFailed();

        config(['backups.database.provider' => 'rds']);
        $this->artisan('production:validate')
            ->expectsOutputToContain('DATABASE_BACKUP_ENABLED must be false when RDS manages backups.')
            ->assertFailed();

        config(['backups.database.enabled' => false, 'database.connections.mysql.driver' => 'pgsql']);
        $this->artisan('production:validate')
            ->expectsOutputToContain('RDS-managed backups require the MySQL connection')
            ->assertFailed();
    }

    public function test_application_backups_cannot_be_silently_disabled(): void
    {
        $this->setSecureProductionConfiguration();
        config(['backups.database.enabled' => false]);
        $this->artisan('production:validate')
            ->expectsOutputToContain('DATABASE_BACKUP_ENABLED must be true.')
            ->assertFailed();
    }

    public function test_short_reservations_and_nonpersistent_queues_are_rejected(): void
    {
        $this->setSecureProductionConfiguration();
        config(['queue.connections.database.retry_after' => 900, 'queue.connections.programmes.retry_after' => 180]);
        $this->artisan('production:validate')
            ->expectsOutputToContain('The general queue retry_after must exceed the 900-second archive timeout.')
            ->expectsOutputToContain('The programmes database queue must reserve jobs for longer')
            ->assertFailed();

        config(['queue.default' => 'deferred']);
        $this->artisan('production:validate')
            ->expectsOutputToContain('QUEUE_CONNECTION must use an asynchronous persistent connection.')
            ->assertFailed();
    }

    public function test_worker_queue_name_and_maintenance_guard_must_match(): void
    {
        $this->setSecureProductionConfiguration();
        config(['queue.connections.database.queue' => 'unprocessed', 'app.maintenance.driver' => 'cache']);
        $this->artisan('production:validate')
            ->expectsOutputToContain('The general worker requires the default queue name.')
            ->expectsOutputToContain('APP_MAINTENANCE_DRIVER must be file')
            ->assertFailed();
    }

    public function test_partially_configured_download_signer_is_rejected(): void
    {
        $this->setSecureProductionConfiguration();
        config([
            'downloads.cloudfront.domain' => 'downloads.example.com',
            'downloads.cloudfront.key_pair_id' => null,
            'downloads.cloudfront.private_key' => null,
            'downloads.cloudfront.private_key_path' => null,
        ]);

        $this->artisan('production:validate')
            ->expectsOutputToContain('DOWNLOAD_CLOUDFRONT_KEY_PAIR_ID is required')
            ->assertFailed();
    }

    public function test_local_upload_disks_are_rejected_for_production(): void
    {
        $this->setSecureProductionConfiguration();
        config([
            'operations.filesystem_disk' => 'local',
            'uploads.public_disk' => 'public',
        ]);

        $this->artisan('production:validate')
            ->expectsOutputToContain('OPERATIONS_FILESYSTEM_DISK must use durable shared storage.')
            ->expectsOutputToContain('PUBLIC_UPLOAD_DISK must use durable shared storage.')
            ->assertFailed();
    }

    public function test_s3_roots_cannot_contain_server_paths_and_all_durable_categories_are_checked(): void
    {
        $this->setSecureProductionConfiguration();
        config(['filesystems.disks.s3.root' => '/var/www/storage/app/private', 'durable-storage.disks.derivatives' => 'local']);
        $this->artisan('production:validate')
            ->expectsOutputToContain('derivatives storage must use S3 in production.')
            ->expectsOutputToContain('S3 disk [s3] root must be an intentional object prefix')
            ->assertFailed();
    }

    public function test_s3_configuration_has_empty_remote_roots_instead_of_local_aws_paths(): void
    {
        $configuration = require base_path('config/filesystems.php');
        foreach ($configuration['disks'] as $disk) {
            if ($disk['driver'] === 's3') {
                $this->assertStringNotContainsString('storage/', (string) $disk['root']);
                $this->assertFalse(str_starts_with((string) $disk['root'], '/'));
            }
        }
    }

    public function test_private_test_is_explicit_and_keeps_security_checks(): void
    {
        $this->setSecureProductionConfiguration();
        config([
            'mail.default' => 'array',
            'services.google_maps.browser_key' => '',
            'services.google_maps.server_key' => '',
            'mobile.push.gateway_url' => '',
            'mobile.push.gateway_token' => '',
            'concerts.playback.cloudfront.cookie_domain' => '',
        ]);

        $this->artisan('production:validate --private-test')
            ->expectsOutputToContain('Production launch checks are still required')
            ->assertSuccessful();

        config([
            'security.two_factor.enabled' => false,
            'security.two_factor.enforced' => false,
        ]);
        $this->artisan('production:validate --private-test')
            ->expectsOutputToContain('Two-factor authentication is disabled for private testing')
            ->assertSuccessful();
        $this->artisan('production:validate')
            ->expectsOutputToContain('TWO_FACTOR_ENABLED must be true.')
            ->expectsOutputToContain('TWO_FACTOR_ENFORCED must be true.')
            ->expectsOutputToContain('GOOGLE_MAPS_SERVER_KEY')
            ->expectsOutputToContain('MOBILE_PUSH_GATEWAY_URL')
            ->expectsOutputToContain('MOBILE_PUSH_GATEWAY_TOKEN')
            ->expectsOutputToContain('MAIL_MAILER')
            ->assertFailed();

        config(['app.debug' => true]);
        $this->artisan('production:validate --private-test')
            ->expectsOutputToContain('APP_DEBUG')
            ->assertFailed();

        config(['app.debug' => false]);
        foreach ([[true, false], [false, true], [null, null], [false, null], [null, false]] as [$enabled, $enforced]) {
            config([
                'security.two_factor.enabled' => $enabled,
                'security.two_factor.enforced' => $enforced,
            ]);
            $this->artisan('production:validate --private-test')
                ->expectsOutputToContain('TWO_FACTOR_ENABLED and TWO_FACTOR_ENFORCED')
                ->assertFailed();
        }
    }

    public function test_private_test_refuses_live_integrations_and_cookie_placeholders(): void
    {
        $this->setSecureProductionConfiguration();
        config([
            'services.google_maps.browser_key' => 'configured',
            'concerts.playback.cloudfront.cookie_domain' => '.example.invalid',
        ]);

        $this->artisan('production:validate --private-test')
            ->expectsOutputToContain('MAIL_MAILER=array')
            ->expectsOutputToContain('GOOGLE_MAPS_BROWSER_KEY')
            ->expectsOutputToContain('GOOGLE_MAPS_SERVER_KEY')
            ->expectsOutputToContain('MOBILE_PUSH_GATEWAY_URL')
            ->expectsOutputToContain('MOBILE_PUSH_GATEWAY_TOKEN')
            ->expectsOutputToContain('CLOUDFRONT_CONCERT_COOKIE_DOMAIN')
            ->assertFailed();
    }

    public function test_production_requires_guardduty_even_for_private_trials(): void
    {
        $this->setSecureProductionConfiguration();
        config(['guardduty.plan_arn' => null]);

        foreach (['production:validate', 'production:validate --private-test'] as $command) {
            $this->artisan($command)->expectsOutputToContain('GuardDuty requires')->assertFailed();
        }
    }

    public function test_enabled_photo_uploads_and_archives_must_use_private_durable_disks(): void
    {
        $this->setSecureProductionConfiguration();
        config([
            'programme-media.uploads_enabled' => true,
            'durable-storage.disks.originals' => 'local',
            'durable-storage.disks.derivatives' => 's3_public_uploads',
            'filesystems.disks.s3_public_uploads.visibility' => 'public',
            'durable-storage.disks.archives' => 'local',
        ]);

        $this->artisan('production:validate')
            ->expectsOutputToContain('ORIGINALS storage must use durable shared storage.')
            ->expectsOutputToContain('DERIVATIVES storage must use private storage.')
            ->expectsOutputToContain('ARCHIVES storage must use durable shared storage.')
            ->assertFailed();
    }

    private function setSecureProductionConfiguration(): void
    {
        $this->app['env'] = 'production';
        foreach (array_keys(config('durable-storage.disks')) as $responsibility) {
            config(['durable-storage.disks.'.$responsibility => 's3']);
        }
        config([
            'backups.database.provider' => 'application',
            'backups.database.disk' => 's3',
            'app.debug' => false,
            'app.key' => 'base64:test-key',
            'app.url' => 'https://dancepro.example',
            'deployment.healthcheck_url' => 'https://dancepro.example/up',
            'deployment.vite_hot_file' => sys_get_temp_dir().'/dancepro-no-vite-hot-file',
            'security.two_factor.enabled' => true,
            'security.two_factor.enforced' => true,
            'sanctum.expiration' => 10080,
            'security.mobile_token_expiration' => 10080,
            'session.secure' => true,
            'session.http_only' => true,
            'session.encrypt' => true,
            'session.driver' => 'database',
            'database.default' => 'mysql',
            'backups.database.enabled' => true,
            'backups.database.retention_days' => 30,
            'backups.database.schedule_time' => '02:00',
            'cache.default' => 'database',
            'queue.default' => 'database',
            'queue.connections.database.retry_after' => 960,
            'queue.connections.database.queue' => 'default',
            'app.maintenance.driver' => 'file',
            'services.google_maps.server_key' => 'restricted-server-key',
            'mobile.push.gateway_url' => 'https://push.example/notifications',
            'mobile.push.gateway_token' => 'secret-token',
            'mobile.app.support_url' => 'https://dancepro.example/support',
            'mobile.app.privacy_url' => 'https://dancepro.example/privacy',
            'operations.malware_scan.enabled' => true,
            'filesystems.disks.s3.region' => 'ap-southeast-2',
            'filesystems.disks.s3.bucket' => 'test-bucket',
            'guardduty.plan_arn' => 'arn:aws:guardduty:ap-southeast-2:123456789012:malware-protection-plan/test',
            'guardduty.queue_url' => 'https://sqs.ap-southeast-2.amazonaws.com/123456789012/scans',
            'mail.default' => 'smtp',
            'mail.from.address' => 'noreply@dancepro.example',
            'logging.default' => 'daily',
            'logging.channels.daily.level' => 'warning',
            'operations.filesystem_disk' => 's3',
            'uploads.public_disk' => 's3_public_uploads',
            'downloads.cloudfront.domain' => null,
            'downloads.cloudfront.key_pair_id' => null,
            'downloads.cloudfront.private_key' => null,
            'downloads.cloudfront.private_key_path' => null,
        ]);
    }
}
