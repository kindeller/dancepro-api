<?php

namespace Tests\Feature\Deployment;

use App\Features\Operations\Services\GuardDuty\ScanPlan;
use App\Features\Operations\Services\GuardDuty\ScanQueue;
use App\Features\Operations\Services\GuardDuty\ScanResults;
use App\Features\Operations\Services\MalwareDetected;
use App\Features\Operations\Services\OperationsFileStorage;
use App\Features\Operations\Services\UploadMalwareScanner;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Studios\Jobs\ScanStudioEventFile;
use App\Features\Studios\Models\Studio;
use App\Features\Studios\Models\StudioAccountAccess;
use App\Models\User;
use App\Shared\Uploads\Services\DirectUploads;
use Aws\MockHandler;
use Aws\Result;
use Aws\Sqs\SqsClient;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class GuardDutyUploadsTest extends TestCase
{
    use RefreshDatabase;

    private MockHandler $s3;

    private ScanResults $results;

    protected function connectionsToTransact(): array
    {
        return [config('database.default'), config('database.default').'::write'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->s3 = new MockHandler;
        config([
            'guardduty.enabled' => true,
            'guardduty.plan_arn' => 'arn:aws:guardduty:ap-southeast-2:123456789012:malware-protection-plan/test',
            'guardduty.queue_url' => 'https://sqs.ap-southeast-2.amazonaws.com/123456789012/scans',
            'operations.malware_scan.enabled' => true, 'operations.malware_scan.timeout_seconds' => 0,
            'operations.filesystem_disk' => 's3', 'uploads.direct_enabled' => true,
            'filesystems.disks.s3' => [
                'driver' => 's3', 'bucket' => 'test-bucket', 'region' => 'ap-southeast-2',
                'credentials' => false, 'handler' => $this->s3, 'root' => 'private',
            ],
        ]);
        Storage::forgetDisk('s3');
        $this->results = app(ScanResults::class);
    }

    public function test_sqs_acknowledges_only_recorded_results_and_duplicates_are_safe(): void
    {
        $event = $this->event('private/incoming/test');
        $handler = new MockHandler([new Result(['Messages' => [
            ['Body' => '{}', 'ReceiptHandle' => 'invalid'],
            ['Body' => $event, 'ReceiptHandle' => 'valid'],
        ]]), new Result]);
        $client = new SqsClient(['version' => 'latest', 'region' => 'ap-southeast-2', 'handler' => $handler, 'credentials' => false]);
        (new ScanQueue(app(ScanPlan::class), $this->results, $client))->receive();
        $this->assertSame('DeleteMessage', $handler->getLastCommand()->getName());
        $this->assertSame('valid', $handler->getLastCommand()['ReceiptHandle']);
        $this->results->record($event);
        $this->results->awaitClean('private/incoming/test', 'version+1');
        $this->assertSame(1, DB::connection(config('database.default').'::write')->table('guardduty_scan_results')->count());
    }

    public function test_invalid_sources_and_unversioned_results_are_rejected(): void
    {
        foreach (['account' => 'other', 'region' => 'other', 'resources' => [], 'source' => 'other',
            'detail.s3ObjectDetails.bucketName' => 'elsewhere', 'detail.s3ObjectDetails.objectKey' => 'private/backups/test',
            'detail.s3ObjectDetails.versionId' => 'null'] as $field => $value) {
            $payload = json_decode($this->event('private/incoming/test'), true);
            data_set($payload, $field, $value);
            try {
                $this->results->record(json_encode($payload));
                $this->fail('Accepted '.$field);
            } catch (RuntimeException $error) {
                $this->assertNotEmpty($error->getMessage());
            }
        }
    }

    public function test_uncertain_results_never_release_and_clean_replays_do_not_override_a_threat(): void
    {
        foreach (['UNSUPPORTED', 'ACCESS_DENIED', 'FAILED', 'UNKNOWN', 'THREATS_FOUND'] as $status) {
            $key = 'private/incoming/'.$status;
            $this->results->record($this->event($key, $status));
            try {
                $this->results->awaitClean($key, 'version+1');
                $this->fail('Released '.$status);
            } catch (RuntimeException $error) {
                $this->assertNotEmpty($error->getMessage());
            }
        }
        $this->results->record($this->event($key));
        $this->expectException(MalwareDetected::class);
        $this->results->awaitClean($key, 'version+1');
    }

    public function test_form_threat_prevents_final_storage(): void
    {
        $this->s3->append(function ($command) {
            $this->assertStringStartsWith('private/incoming/forms/', $command['Key']);
            $this->results->record($this->event($command['Key'], 'THREATS_FOUND'));

            return new Result(['VersionId' => 'version+1']);
        });
        $this->expectException(ValidationException::class);
        app(OperationsFileStorage::class)->store(UploadedFile::fake()->createWithContent('test.pdf', 'sample'), 'documents');
    }

    public function test_customer_completion_waits_for_the_exact_version_then_copies_to_the_original_destination(): void
    {
        $user = User::factory()->customer()->create();
        $service = app(DirectUploads::class);
        $this->s3->append(new Result(['UploadId' => 'upload']));
        $upload = $service->start($user, $this->input() + ['purpose' => 'customer', 'target_path' => '/my/messages', 'target_method' => 'POST', 'field' => 'attachment']);
        $key = 'private/'.$upload->storage_key;
        $this->assertStringStartsWith('private/incoming/direct-uploads/', $key);
        $this->results->record($this->event($key));
        $this->s3->append($this->objectHead('different'));
        try {
            $service->complete($user, $upload, [['part_number' => 1]]);
            $this->fail('A stale clean result was accepted');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('timed out', $error->getMessage());
        }
        $this->assertSame('uploading', $upload->fresh()->status);
        $this->s3->append($this->objectHead('version+1'), new Result);
        $completed = $service->complete($user, $upload, [['part_number' => 1]]);
        $this->assertSame('complete', $completed->status);
        $this->assertSame('direct-uploads/'.$upload->uuid.'/source', $completed->storage_key);
        $this->assertSame(rawurlencode('test-bucket/'.$key).'?versionId=version%2B1', $this->s3->getLastCommand()['CopySource']);
        $service->complete($user, $upload, [['part_number' => 1]]);
    }

    public function test_studio_video_is_unavailable_until_the_worker_releases_it(): void
    {
        $studio = Studio::create(['name' => 'Studio']);
        $user = User::factory()->customer()->create();
        StudioAccountAccess::create(['studio_id' => $studio->id, 'user_id' => $user->id, 'email' => $user->email, 'role' => 'director', 'status' => 'active', 'activated_at' => now()]);
        $event = SchedulingEvent::create(['name' => 'Event', 'event_type' => 'concert', 'event_date' => now()->addDay(), 'studio_id' => $studio->id]);
        $this->s3->append(new Result(['UploadId' => 'upload']), $this->objectHead('version+1'));
        $service = app(DirectUploads::class);
        $upload = $service->start($user, $this->input() + ['purpose' => 'studio', 'event_uuid' => $event->uuid, 'kind' => 'studio_video']);
        $completed = $service->complete($user, $upload, [['part_number' => 1]]);
        $this->assertFalse($completed->studioFile->isAvailable());
        $this->results->record($this->event('private/'.$completed->storage_key));
        $this->s3->append(new Result, new Result(['Body' => Utils::streamFor('123456789')]));
        app()->call([new ScanStudioEventFile($upload->id), 'handle']);
        $file = $completed->studioFile->fresh();
        $this->assertTrue($file->is_current);
        $this->assertSame('clean', $file->scan_status);
        $this->assertSame($file->storage_key, $upload->fresh()->storage_key);
        $this->assertStringStartsWith('studio-event-files/', $file->storage_key);
    }

    public function test_preflight_rejects_a_queue_for_another_account(): void
    {
        config(['guardduty.queue_url' => 'https://sqs.ap-southeast-2.amazonaws.com/000000000000/scans']);
        $this->expectException(RuntimeException::class);
        app(ScanPlan::class);
    }

    public function test_health_check_requires_versioning_and_an_accessible_queue(): void
    {
        $handler = new MockHandler([new Result]);
        $client = new SqsClient(['version' => 'latest', 'region' => 'ap-southeast-2', 'credentials' => false, 'handler' => $handler]);
        $this->app->instance(SqsClient::class, $client);
        $this->s3->append(new Result(['Status' => 'Enabled']), new Result(['Status' => 'Suspended']));
        app(UploadMalwareScanner::class)->assertAvailable();
        $this->assertSame('GetQueueAttributes', $handler->getLastCommand()->getName());
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('versioning');
        app(UploadMalwareScanner::class)->assertAvailable();
    }

    public function test_internal_form_references_are_blocked_on_a_threat(): void
    {
        $user = User::factory()->admin()->create();
        $service = app(DirectUploads::class);
        $this->s3->append(new Result(['UploadId' => 'upload']), $this->objectHead('version+1'));
        $upload = $service->start($user, $this->input() + ['purpose' => 'internal', 'target_path' => '/admin/studios', 'target_method' => 'POST', 'field' => 'attachment']);
        $this->results->record($this->event('private/'.$upload->storage_key, 'THREATS_FOUND'));
        try {
            $service->complete($user, $upload, [['part_number' => 1]]);
            $this->fail('Infected upload completed');
        } catch (ValidationException $error) {
            $this->assertSame('uploading', $upload->fresh()->status);
            $this->assertSame('HeadObject', $this->s3->getLastCommand()->getName());
        }
    }

    private function input(): array
    {
        return ['original_name' => 'test.txt', 'size_bytes' => 9, 'content_type' => 'text/plain', 'checksum' => 'rosUhgp5mIg='];
    }

    private function objectHead(string $version): Result
    {
        return new Result(['VersionId' => $version, 'ContentLength' => 9, 'ChecksumCRC64NVME' => 'rosUhgp5mIg=']);
    }

    private function event(string $key, string $status = 'NO_THREATS_FOUND'): string
    {
        return json_encode([
            'source' => 'aws.guardduty', 'detail-type' => 'GuardDuty Malware Protection Object Scan Result',
            'region' => 'ap-southeast-2', 'account' => '123456789012', 'resources' => [config('guardduty.plan_arn')],
            'detail' => ['schemaVersion' => '1.0', 'resourceType' => 'S3_OBJECT', 'scanStatus' => 'COMPLETED',
                's3ObjectDetails' => ['bucketName' => 'test-bucket', 'objectKey' => $key, 'versionId' => 'version+1'],
                'scanResultDetails' => ['scanResultStatus' => $status]],
        ], JSON_THROW_ON_ERROR);
    }
}
