<?php

namespace Tests\Feature\Programmes;

use App\Features\Bookings\Models\ConcertBooking;
use App\Features\Bookings\Models\ConcertBookingItem;
use App\Features\Concerts\Models\Concert;
use App\Features\Crew\Models\CrewRole;
use App\Features\Customers\Services\CustomerMobileVideoVersion;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Services\S3MediaStorage;
use App\Features\Programmes\Jobs\VerifyMultipartVideo;
use App\Features\Programmes\Models\CompetitionVideoFile;
use App\Features\Programmes\Models\ConcertVideoFile;
use App\Features\Programmes\Models\Programme;
use App\Features\Programmes\Models\ProgrammeUploadPlan;
use App\Features\Programmes\Services\CompetitionVideoHolds;
use App\Features\Programmes\Services\CompetitionVideoUploads;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PairedVideoUploadTest extends TestCase
{
    use RefreshDatabase;

    private function manifest(string $name, bool $competition = false): array
    {
        return ['schema_version' => 1, 'batch_uuid' => (string) Str::uuid(), 'files' => [[
            'file_uuid' => (string) Str::uuid(), 'preparation_uuid' => (string) Str::uuid(),
            'profile' => $competition ? 'apple-h264-aac-half-size-adaptive-v3' : 'apple-h264-aac-half-size-concert-720-v4',
            'original' => ['file_name' => $name, 'byte_count' => 16, 'content_type' => 'video/mp4', 'sha256' => hash('sha256', 'a video original')],
            'mobile' => ['file_name' => 'fallback.mp4', 'byte_count' => 6, 'content_type' => 'video/mp4', 'sha256' => hash('sha256', 'mobile')],
        ]]];
    }

    public function test_concert_pair_resumes_verifies_and_stays_private(): void
    {
        [$admin, $event] = $this->fixture();
        config(['filesystems.disks.s3_concerts.driver' => 'local']);
        $this->apiAs($admin);
        $manifest = $this->manifest('Concert.mp4');
        $base = "/api/staff/events/$event->uuid/paired-videos/v1";
        $this->getJson("$base/capability")->assertOk()->assertJsonPath('data.schema_version', 1);
        $invalid = $manifest;
        $invalid['files'][0]['mobile']['byte_count'] = 9;
        $this->postJson("$base/batches", $invalid)->assertUnprocessable();
        $batch = $this->postJson("$base/batches", $manifest)->assertOk()->json('data');
        $invalid['files'][0]['mobile']['byte_count'] = 5;
        $this->postJson("$base/batches", $invalid)->assertConflict();
        $path = "$base/batches/".$batch['batch_uuid'].'/files/'.$batch['files'][0]['file_uuid'];
        $this->postJson(str_replace('paired-videos/v1', 'concert-videos', $path).'/verify')->assertConflict();
        $this->apiAs(User::factory()->admin()->create())->postJson("$path/original/address")->assertNotFound();
        $this->apiAs($admin);
        $asset = $this->upload($base, $manifest);
        $this->assertSame($batch['files'][0]['asset_uuid'], $asset->uuid);
        $this->assertFalse($asset->is_visible);
        $this->assertSame('draft', $asset->collection->status->value);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_competition_pair_matches_the_routine_and_respects_hold(bool $manual): void
    {
        config(['filesystems.disks.s3_competitions.driver' => 'local']);
        Storage::fake('s3_competitions');
        $staff = User::factory()->staff()->create();
        $event = SchedulingEvent::create(['name' => 'Video event', 'event_type' => 'competition', 'event_date' => now()->toDateString()]);
        $role = CrewRole::where('code', 'competition-videographer')->firstOrFail();
        $event->roleRequirements()->create(['crew_role_id' => $role->id, 'quantity' => 1]);
        $programme = Programme::create(['scheduling_event_id' => $event->id]);
        $day = (string) Str::uuid();
        $section = (string) Str::uuid();
        $item = (string) Str::uuid();
        $nodes = [
            ['uuid' => $day, 'kind' => 'day', 'title' => 'Friday', 'date' => now()->toDateString()],
            ['uuid' => $section, 'kind' => 'section', 'number' => '07', 'title' => 'Jazz', 'parent_uuid' => $day],
            ['uuid' => $item, 'kind' => 'item', 'number' => '03', 'title' => 'Jessica', 'parent_uuid' => $section],
        ];
        $snapshot = ['event_type' => 'competition', 'event_code' => 'EDC926', 'nodes' => $nodes];
        $revision = $programme->revisions()->create(['version' => 1, 'confirmed_at' => now(), 'snapshot' => $snapshot]);
        $plan = ProgrammeUploadPlan::create(['programme_id' => $programme->id, 'programme_revision_id' => $revision->id,
            'digest' => hash('sha256', json_encode($snapshot)), 'snapshot' => $snapshot]);

        app(CompetitionVideoHolds::class)->set($event, $staff, $item, true);
        $this->apiAs($staff);
        $manifest = $this->manifest($manual ? 'unmatched.mp4' : 'EDC926_07_03.mp4', true) + ['role_uuid' => $role->uuid, 'plan_uuid' => $plan->uuid];
        $base = "/api/staff/events/$event->uuid/paired-videos/v1";
        $this->getJson("$base/capability?role_uuid=".Str::uuid())->assertConflict();
        $this->getJson("$base/capability?role_uuid=$role->uuid")->assertOk();
        $assign = function () use ($event, $item): void {
            $file = CompetitionVideoFile::sole();
            $this->assertNull($file->item_uuid);
            app(CompetitionVideoUploads::class)->assign($event, $file, $item);
        };
        $asset = $this->upload($base, $manifest, $manual ? $assign : null);
        $this->assertSame($item, $asset->collection->metadata['item_uuid']);
        $this->assertFalse($asset->is_visible);
        $this->assertSame('private', $asset->collection->visibility->value);
        app(CompetitionVideoHolds::class)->set($event, $staff, $item, false);
        $this->assertTrue($asset->fresh()->is_visible);
        $manifest['batch_uuid'] = (string) Str::uuid();
        $manifest['files'][0]['file_uuid'] = (string) Str::uuid();
        $this->postJson("$base/batches", $manifest)->assertOk()->assertJsonPath('data.completed', true)
            ->assertJsonPath('data.already_uploaded.0', $manifest['files'][0]['file_uuid']);
        $this->assertDatabaseCount('media_assets', 1);
        $manifest['batch_uuid'] = (string) Str::uuid();
        $manifest['files'][0]['mobile']['sha256'] = hash('sha256', 'change');
        $this->postJson("$base/batches", $manifest)->assertConflict();
    }

    public function test_large_original_resumes_from_provider_parts_and_requires_full_file_verification(): void
    {
        [$admin, $event] = $this->fixture();
        $this->apiAs($admin);
        $manifest = $this->manifest('Long.mp4');
        $manifest['files'][0]['original']['byte_count'] = 6 * 1024 ** 3;
        $base = "/api/staff/events/$event->uuid/paired-videos/v1/batches";
        $this->postJson($base, $manifest)->assertOk();
        $path = $base.'/'.$manifest['batch_uuid'].'/files/'.$manifest['files'][0]['file_uuid'].'/original';
        config(['filesystems.disks.s3_concerts.driver' => 's3', 'media.multipart_part_size_bytes' => 67108864]);
        $client = \Mockery::mock();
        $client->shouldReceive('createMultipartUpload')->once()->withArgs(fn ($args) => $args['ChecksumAlgorithm'] === 'SHA256' && str_starts_with($args['Key'], 'media/concerts/'))->andReturn(['UploadId' => 'fake-session']);
        $sha = hash('sha256', 'part');
        $client->shouldReceive('getCommand')->once()->withArgs(fn ($name, $args) => $name === 'UploadPart'
            && $args['ChecksumSHA256'] === base64_encode(hex2bin($sha)) && $args['PartNumber'] === 1)->andReturn('command');
        $client->shouldReceive('createPresignedRequest')->once()->andReturn(new Request('PUT', 'https://example.test/part'));
        $part = ['PartNumber' => 1, 'Size' => 67108864, 'ChecksumSHA256' => base64_encode(hex2bin($sha)), 'ETag' => 'test'];
        $parts = array_map(fn ($number) => ['PartNumber' => $number] + $part, range(1, 96));
        $client->shouldReceive('getPaginator')->twice()->andReturn([['Parts' => [$part]]], [['Parts' => $parts]]);
        $client->shouldReceive('completeMultipartUpload')->once()->withArgs(fn ($args) => $args['IfNoneMatch'] === '*' && count($args['MultipartUpload']['Parts']) === 96)->andReturn([]);
        $adapter = \Mockery::mock();
        $adapter->shouldReceive('getClient')->andReturn($client);
        $this->mock(S3MediaStorage::class, function ($mock) use ($adapter) {
            $mock->shouldReceive('s3Context')->andReturn([$adapter, 'fake', 'media/concerts/fake.mp4']);
            $mock->shouldReceive('clientHeaders')->andReturn([]);
            $mock->shouldReceive('head')->andReturn(null, null, null, ['size' => 6 * 1024 ** 3, 'content_type' => 'video/mp4', 'checksum_sha256' => 'composite-96']);
        });
        Queue::fake();
        $this->postJson("$path/address")->assertOk()->assertJsonPath('data.part_size', 67108864);
        $this->postJson("$path/part", ['number' => 97, 'sha256' => $sha])->assertConflict();
        $this->postJson("$path/part", ['number' => 1, 'sha256' => $sha])->assertOk()->assertJsonPath('data.upload.url', 'https://example.test/part');
        $this->postJson("$path/address")->assertOk()->assertJsonPath('data.parts.0.sha256', $sha);
        $this->postJson("$path/verify")->assertOk()->assertJsonPath('data.pending', true)->assertJsonPath('data.verified', false);
        Queue::assertPushed(VerifyMultipartVideo::class);
        $this->assertDatabaseCount('media_assets', 0);
    }

    public function test_worker_checks_full_and_composite_hashes_before_accepting_a_pair(): void
    {
        [$admin, $event] = $this->fixture();
        $this->apiAs($admin);
        $manifest = $this->manifest('Full.mp4');
        $this->postJson("/api/staff/events/$event->uuid/paired-videos/v1/batches", $manifest)->assertOk();
        $file = ConcertVideoFile::sole();
        $pair = $file->paired_upload;
        $client = \Mockery::mock();
        $adapter = \Mockery::mock();
        $adapter->shouldReceive('getClient')->andReturn($client);
        $storage = \Mockery::mock(S3MediaStorage::class);
        foreach (['original' => 'a video original', 'mobile' => 'broken'] as $kind => $bytes) {
            $pair[$kind]['part_size'] = 5;
            $digests = array_map(fn ($part) => hash('sha256', $part, true), str_split($bytes, 5));
            $pair[$kind]['provider_checksum'] = base64_encode(hash('sha256', implode('', $digests), true)).'-'.count($digests);
            $storage->shouldReceive('s3Context')->with('s3_concerts', $pair[$kind]['key'])->andReturn([$adapter, 'bucket', $kind]);
            $client->shouldReceive('getObject')->withArgs(fn ($args) => $args['Key'] === $kind && $args['@http']['stream'])
                ->andReturn(['Body' => Utils::streamFor($bytes)]);
        }
        $file->update(['paired_upload' => $pair]);
        (new VerifyMultipartVideo($file, 'original'))->handle($storage);
        (new VerifyMultipartVideo($file->refresh(), 'mobile'))->handle($storage);
        $file->refresh();
        $this->assertTrue($file->paired_upload['original']['verified']);
        $this->assertTrue($file->paired_upload['mobile']['failed']);
        $this->assertNull($file->verified_at);
    }

    private function upload(string $base, array $manifest, ?callable $assign = null): MediaAsset
    {
        $batch = $this->postJson("$base/batches", $manifest)->assertOk()->json('data');
        $url = "$base/batches/".$batch['batch_uuid'];
        $path = "$url/files/".$batch['files'][0]['file_uuid'];
        foreach (['original' => 'a video original', 'mobile' => 'mobile'] as $kind => $bytes) {
            $this->postJson("$url/complete", ['all_items_included' => true])->assertConflict();
            $put = $this->postJson("$path/$kind/address")->assertOk()->json('data.upload.url');
            $this->call('PUT', $put, [], [], [], ['HTTP_ACCEPT' => 'application/json'], str_repeat('x', strlen($bytes)))->assertUnprocessable();
            $this->call('PUT', $put, [], [], [], [], $bytes)->assertNoContent();
            $this->postJson("$path/$kind/verify")->assertOk()->assertJsonPath('data.verified', true)->assertJsonPath('data.pair_verified', $kind === 'mobile');
            $this->postJson("$base/batches", $manifest)->assertOk()->assertJsonPath('data.files.0.'.$kind.'_verified', true);
            $this->call('PUT', $put, [], [], [], [], $bytes)->assertConflict();
        }
        if ($assign) {
            $this->postJson("$url/complete", ['all_items_included' => true])->assertConflict();
            $assign();
        }
        $this->assertDatabaseCount('media_assets', 0);
        $this->postJson("$url/complete", ['all_items_included' => true])->assertOk()->assertJsonPath('data.completed', true);
        $this->postJson("$url/complete", ['all_items_included' => true])->assertOk();
        $asset = MediaAsset::sole();
        $version = app(CustomerMobileVideoVersion::class)->resolve($asset);
        $this->assertSame(base64_encode(hash('sha256', 'mobile', true)), $version['checksum_sha256']);
        $this->assertSame('mobile', Storage::disk($asset->storage_disk)->get($version['key']));
        $this->assertSame('a video original', Storage::disk($asset->storage_disk)->get($asset->storage_key));

        return $asset;
    }

    private function apiAs(User $user): static
    {
        $user->withAccessToken($user->createToken('Upload test', ['concert-media:upload'])->accessToken);

        return $this->actingAs($user, 'sanctum');
    }

    private function fixture(): array
    {
        Storage::fake('s3_concerts');
        $admin = User::factory()->admin()->create();
        $event = SchedulingEvent::create(['name' => 'Upload concert', 'event_type' => 'concert', 'event_date' => today()->addDays(10)]);
        $booking = ConcertBooking::create(['status' => 'approved', 'studio_name' => 'Upload studio', 'contact_name' => 'Director',
            'contact_email' => 'upload@example.test', 'contact_phone' => '0400000000', 'wants_concert_videography' => true]);
        $item = ConcertBookingItem::create(['concert_booking_id' => $booking->id, 'scheduling_event_id' => $event->id,
            'item_type' => 'concert', 'title' => $event->name, 'event_date' => $event->event_date, 'starts_at' => '18:00', 'finishes_at' => '20:00', 'venue_name' => 'Theatre', 'venue_address' => 'Street']);
        Concert::factory()->create(['concert_booking_item_id' => $item->id]);

        return [$admin, $event];
    }
}
