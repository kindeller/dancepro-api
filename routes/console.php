<?php

use App\Features\Auth\Actions\PruneApiIdempotencyRecords;
use App\Features\Concerts\Actions\PruneConcertFamilyContactData;
use App\Features\Contacts\Actions\ExportContactDirectory;
use App\Features\Contacts\Actions\ImportContactDirectory;
use App\Features\Customers\Actions\BackfillCustomerInbox;
use App\Features\Customers\Actions\PruneCustomerMediaArchives;
use App\Features\Customers\Actions\PruneMediaCodeFailures;
use App\Features\Customers\Actions\SendGuestGalleryReleaseNotifications;
use App\Features\Deployment\Actions\MigratePublicUploads;
use App\Features\Deployment\Services\DatabaseBackup;
use App\Features\Deployment\Services\MigrationTarget;
use App\Features\Deployment\Services\ProductionDependencyCheck;
use App\Features\Deployment\Services\ProductionEnvironmentValidator;
use App\Features\Downloads\Actions\PruneDownloadAccesses;
use App\Features\Notifications\Actions\CreateDailyActionDigests;
use App\Features\Notifications\Actions\CreateShiftArrivalReminders;
use App\Features\Operations\Actions\SecureExistingInternalDocuments;
use App\Features\Operations\Services\GuardDuty\ScanQueue;
use App\Features\Payments\Services\CustomerMediaNotifications;
use App\Features\Scheduling\Actions\RecordScheduledFinishes;
use App\Features\StudioBilling\Services\ReconcileStudioInvoicePayments;
use App\Features\Studios\Actions\RetryStudioFileScans;
use App\Features\Tracking\Actions\CreateConcertTrackerAlerts;
use App\Features\Tracking\Actions\RehearseConcertEmail;
use App\Features\Tracking\Services\ConcertTrackerAutomation;
use App\Features\Venues\Actions\ImportVenueCatalog;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('uploads:retry-scans {--include-failed : Retry failed or limit-blocked files after fixing scanner configuration}', function (): void {
    $this->info('Queued '.app(RetryStudioFileScans::class)->execute((bool) $this->option('include-failed')).' studio file scans.');
})->purpose('Recover interrupted studio scan dispatches without deleting S3 files');
Schedule::command('uploads:retry-scans')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('production:migration-target', function (MigrationTarget $target): void {
    $this->line($target->fingerprint(app('db')->connection(), 'dancepro_app'));
})->purpose('Identify the application database for the deployment migration check');

Artisan::command('production:validate {--private-test : Check isolated testing without Maps, push, mail delivery or signed cookies}', function (ProductionEnvironmentValidator $validator): int {
    $privateTest = (bool) $this->option('private-test');
    $errors = $validator->errors($privateTest);

    if ($errors === []) {
        if ($privateTest) {
            if (config('security.two_factor.enabled') === false) {
                $this->warn('Two-factor authentication is disabled for private testing. Restore both 2FA settings before public access.');
            }
            $this->warn('Private test configuration passed. Production launch checks are still required.');
        } else {
            $this->info('Production environment validation passed.');
        }

        return self::SUCCESS;
    }

    $this->error('Production environment validation failed:');
    foreach ($errors as $error) {
        $this->line(" - {$error}");
    }

    return self::FAILURE;
})->purpose('Refuse deployment when production configuration is unsafe or incomplete');

Artisan::command('database:backup {--prune}', function (DatabaseBackup $backup): int {
    $result = $backup->create((bool) $this->option('prune'));
    $this->info('Verified database backup: '.$result['path']);
    $this->line("Size: {$result['bytes']} bytes");
    $this->line('SHA-256: '.$result['sha256']);
    $this->line("Expired backups removed: {$result['removed']}");

    return self::SUCCESS;
})->purpose('Create and verify a private compressed database backup');

Artisan::command('database:backup-verify {archive}', function (DatabaseBackup $backup): int {
    $result = $backup->verify($this->argument('archive'));
    $this->info('Database backup archive verified.');
    $this->line("Size: {$result['bytes']} bytes");
    $this->line('SHA-256: '.$result['sha256']);

    return self::SUCCESS;
})->purpose('Verify the integrity and checksum of a database backup archive');

Artisan::command('production:check-dependencies {--private-test : Check isolated testing with signed URLs and in-memory mail}', function (ProductionDependencyCheck $check): int {
    $privateTest = (bool) $this->option('private-test');
    if ($privateTest) {
        $this->warn('Private test only. Email delivery, Maps, push and signed cookies are disabled.');
    }
    foreach ($check->run($privateTest) as $dependency) {
        $this->info("OK: {$dependency}");
    }

    return self::SUCCESS;
})->purpose('Verify production database, cache, private storage, mail and queue dependencies');

Artisan::command('production:healthcheck-url', function (): int {
    $this->line((string) config('deployment.healthcheck_url'));

    return self::SUCCESS;
})->purpose('Print the configured production health-check URL');

Artisan::command('downloads:prune-accesses', function (PruneDownloadAccesses $prune): int {
    $this->info('Removed '.$prune->execute().' expired download access record(s).');

    return self::SUCCESS;
})->purpose('Remove download access records beyond the configured retention period');

Artisan::command('api:prune-idempotency', function (PruneApiIdempotencyRecords $prune): int {
    $this->info('Removed '.$prune->execute().' expired API idempotency record(s).');

    return self::SUCCESS;
})->purpose('Remove expired mobile API idempotency records');

Schedule::command('downloads:prune-accesses')->daily()->withoutOverlapping();
Schedule::call(fn () => app(PruneCustomerMediaArchives::class)->execute())
    ->name('customers:prune-media-archives')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('api:prune-idempotency')->hourly()->withoutOverlapping()->onOneServer();
Schedule::call(fn () => app(CreateShiftArrivalReminders::class)->execute())
    ->name('notifications:shift-arrival-reminders')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();
Schedule::call(fn () => app(CreateDailyActionDigests::class)->execute())
    ->name('notifications:daily-action-digest')
    ->dailyAt('10:00')
    ->timezone((string) config('app.timezone'))
    ->withoutOverlapping()
    ->onOneServer();
Schedule::call(fn () => app(SendGuestGalleryReleaseNotifications::class)->execute())
    ->name('customers:guest-gallery-release-notifications')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();
Schedule::call(fn () => app(CustomerMediaNotifications::class)->sendExpiryReminders())
    ->name('customers:media-expiry-reminders')
    ->dailyAt('10:30')
    ->timezone((string) config('app.timezone'))
    ->withoutOverlapping()
    ->onOneServer();
Schedule::call(fn () => app(CreateConcertTrackerAlerts::class)->execute())
    ->name('tracker:create-alerts')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();
Schedule::call(fn () => app(ConcertTrackerAutomation::class)->scheduleAutomatic())
    ->name('tracker:schedule-automatic-email')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();
Schedule::command('database:backup --prune')
    ->dailyAt((string) config('backups.database.schedule_time'))
    ->timezone((string) config('app.timezone'))
    ->when(fn (): bool => config('backups.database.provider') === 'application' && (bool) config('backups.database.enabled'))
    ->withoutOverlapping(180)
    ->onOneServer();

Artisan::command('uploads:migrate-public {--from=public} {--apply}', function (MigratePublicUploads $migrate): int {
    $summary = $migrate->execute((string) $this->option('from'), (bool) $this->option('apply'));
    $verb = $summary['applied'] ? 'Copied' : 'Would copy';
    $this->info("{$verb} {$summary['copied']} of {$summary['tracked']} tracked public upload(s).");
    $this->line("Already present: {$summary['already_present']}; missing: {$summary['missing']}.");
    if (! $summary['applied']) {
        $this->warn('Dry-run only. Run again with --apply after reviewing the result. Source files are retained.');
    }

    return $summary['missing'] > 0 ? self::FAILURE : self::SUCCESS;
})->purpose('Copy tracked public uploads to the configured durable disk');

Artisan::command('venues:import {source?}', function (ImportVenueCatalog $import): int {
    $source = $this->argument('source') ?: storage_path('app/private/imports/venue-maps');
    $summary = $import->execute($source);

    $this->info("Imported {$summary['venues']} venues, {$summary['maps']} maps and {$summary['references']} reference image(s).");
    $this->info("Removed {$summary['removed']} unmatched placeholder venue(s).");

    return self::SUCCESS;
})->purpose('Import the reconciled DancePro venue catalog and supplied maps');

Artisan::command('contacts:export {archive=imports/contact-directory.zip}', function (ExportContactDirectory $export): int {
    $summary = $export->execute($this->argument('archive'));

    $this->info("Exported {$summary['studios']} studios, {$summary['studio_contacts']} studio contacts, {$summary['competitions']} competitions and {$summary['competition_staff']} competition staff.");
    $this->info("Included {$summary['logos']} logos in {$summary['path']}.");
    $this->warn('This private archive contains personal contact information. Transfer and retain it securely.');

    return self::SUCCESS;
})->purpose('Export studio and competition contacts with logos to a private transfer archive');

Artisan::command('contacts:import {archive=imports/contact-directory.zip} {--apply} {--force}', function (ImportContactDirectory $import): int {
    if ($this->option('apply') && app()->environment('production') && ! $this->option('force')) {
        $this->error('Production imports require both --apply and --force after a successful dry-run.');

        return self::FAILURE;
    }

    $summary = $import->execute($this->argument('archive'), (bool) $this->option('apply'));
    $verb = $summary['applied'] ? 'Imported' : 'Validated';
    $this->info("{$verb} {$summary['studios']} studios, {$summary['studio_contacts']} studio contacts, {$summary['competitions']} competitions, {$summary['competition_staff']} competition staff and {$summary['logos']} logos.");
    $this->line("Studios: {$summary['new_studios']} new, {$summary['updated_studios']} updates. Competitions: {$summary['new_competitions']} new, {$summary['updated_competitions']} updates.");
    if (! $summary['applied']) {
        $this->warn('Dry-run only. Run again with --apply to write the validated directory. Production also requires --force.');
    }

    return self::SUCCESS;
})->purpose('Validate or import a private studio and competition contact archive');

Artisan::command('operations:secure-documents {--apply} {--force}', function (SecureExistingInternalDocuments $secure): int {
    if ($this->option('apply') && app()->environment('production') && ! $this->option('force')) {
        $this->error('Production changes require both --apply and --force after a successful dry-run.');

        return self::FAILURE;
    }

    $summary = $secure->execute((bool) $this->option('apply'));
    $verb = $summary['applied'] ? 'Secured' : 'Found';
    $this->info("{$verb} {$summary['tracked']} tracked internal document(s): {$summary['public']} public, {$summary['already_private']} already private and {$summary['missing']} missing.");
    if ($summary['applied']) {
        $this->info("Moved {$summary['moved']} document(s) to private storage and removed their verified public copies.");
    } else {
        $this->warn('Dry-run only. Run again with --apply to move files. Production also requires --force.');
    }

    return $summary['missing'] > 0 ? self::FAILURE : self::SUCCESS;
})->purpose('Move tracked operational documents out of public storage');

Artisan::command('shifts:record-scheduled-finishes', function (RecordScheduledFinishes $record): int {
    $this->info('Recorded '.$record->execute().' scheduled finish time(s).');

    return self::SUCCESS;
})->purpose('Fill missing clock-outs with scheduled finish times after a two-hour grace period');

Schedule::command('shifts:record-scheduled-finishes')->everyMinute()->withoutOverlapping()->onOneServer();

Artisan::command('tracker:rehearse-email {delivery : Delivery UUID} {--at= : Simulated date/time for this message only}', function (RehearseConcertEmail $rehearse): int {
    $delivery = $rehearse->execute($this->argument('delivery'), $this->option('at'));
    $this->info('Test email status: '.$delivery->status.'. Local inbox: '.config('services.local_mailpit_url'));

    return self::SUCCESS;
})->purpose('Capture one simulated tracker email locally without processing other queued jobs');

Artisan::command('studio-invoices:reconcile', function (ReconcileStudioInvoicePayments $reconcile): int {
    $this->info('Checked '.$reconcile->execute().' studio invoice(s) with pending Braintree payments.');

    return self::SUCCESS;
})->purpose('Reconcile pending studio card payments without submitting new charges');
Schedule::command('studio-invoices:reconcile')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();

Artisan::command('customers:sync-inbox', function (): void {
    app(BackfillCustomerInbox::class)->execute();
    $this->info('Existing customer notices and conversations are available in My Messages. No emails were sent.');
})->purpose('Idempotently import existing customer correspondence into My Messages');

Schedule::call(fn () => app(PruneConcertFamilyContactData::class)->execute())
    ->name('concerts:prune-family-contact-data')->daily()->withoutOverlapping()->onOneServer();

Artisan::command('uploads:guardduty-results {--once}', function (): void {
    $queue = app(ScanQueue::class);
    do {
        $queue->receive();
    } while (! $this->option('once'));
})->purpose('Consume GuardDuty scan results from the dedicated EventBridge SQS queue');

Schedule::call(fn () => app(PruneMediaCodeFailures::class)->execute())
    ->name('customers:prune-media-code-failures')->daily()->withoutOverlapping()->onOneServer();
