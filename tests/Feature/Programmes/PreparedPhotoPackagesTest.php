<?php

namespace Tests\Feature\Programmes;

use App\Features\Auth\Support\TokenAbility;
use App\Features\Bookings\Models\ConcertBooking;
use App\Features\Bookings\Models\ConcertBookingItem;
use App\Features\Concerts\Models\Concert;
use App\Features\Crew\Models\CrewProfile;
use App\Features\Crew\Models\CrewRole;
use App\Features\Customers\Models\CustomerCompetitionRegistration;
use App\Features\Customers\Models\CustomerStudio;
use App\Features\Customers\Services\ConcertPhotoPreview;
use App\Features\Customers\Services\PhotoDeliveryUrls;
use App\Features\Customers\Services\PurchasedPhotoThumbnail;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Models\MediaCollection;
use App\Features\Media\Models\MediaWatermark;
use App\Features\Media\Services\AdminTopPics;
use App\Features\Media\Services\MediaWatermarkRenderer;
use App\Features\Media\Services\MediaWatermarks;
use App\Features\Orders\Models\Order;
use App\Features\Orders\Models\OrderItem;
use App\Features\Orders\Models\OrderMediaAssetDownload;
use App\Features\Orders\Services\ActivateOrderMediaEntitlement;
use App\Features\Programmes\Actions\SyncProgramme;
use App\Features\Programmes\Models\PreparedPhotoPackage;
use App\Features\Programmes\Models\Programme;
use App\Features\Programmes\Models\ProgrammePhotoFile;
use App\Features\Programmes\Services\PhotoProcessingProfiles;
use App\Features\Programmes\Services\ProgrammePhotoPreview;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Studios\Models\Studio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\AuthenticatesApiTokens;
use Tests\TestCase;

class PreparedPhotoPackagesTest extends TestCase
{
    use AuthenticatesApiTokens, RefreshDatabase;

    private function fixture(bool $competition = true, string $station = 'p1', ?string $originalPath = null): array
    {
        Storage::fake('local');
        $user = User::factory()->staff()->create();
        $event = SchedulingEvent::create(['name' => 'Prepared photos', 'event_type' => $competition ? 'competition' : 'concert', 'event_date' => '2026-10-08']);
        $programme = Programme::create(['scheduling_event_id' => $event->id]);
        $role = CrewRole::where('code', ($competition ? 'competition' : 'concert').'-photographer-'.$station)->firstOrFail();
        $crew = CrewProfile::factory()->create();
        $shift = $event->shifts()->create(['shift_date' => '2026-10-08', 'period' => $competition ? 'morning' : null]);
        $shift->assignments()->create(['crew_role_id' => $role->id, 'crew_profile_id' => $crew->id, 'status' => 'published']);
        $itemUuid = (string) Str::uuid();
        $day = (string) Str::uuid();
        $section = (string) Str::uuid();
        $nodes = [['uuid' => $itemUuid, 'kind' => 'item', 'title' => 'Dance one', 'number' => '1',
            'parent_uuid' => $competition ? $section : null, 'folder_number' => '01', 'folder_title' => 'Dance one']];
        if ($competition) {
            $nodes = array_merge([['uuid' => $day, 'kind' => 'day', 'title' => 'Thursday', 'date' => '2026-10-08'],
                ['uuid' => $section, 'kind' => 'section', 'title' => 'Section', 'parent_uuid' => $day, 'number' => '1']], $nodes);
        }
        $revision = $programme->revisions()->create(['version' => 1, 'confirmed_at' => now(), 'snapshot' => [
            'schema_version' => 1, 'event_uuid' => $event->uuid, 'event_type' => $event->event_type->value,
            'programme_uuid' => $programme->uuid, 'event_name' => $event->name, 'version' => 1, 'nodes' => $nodes,
        ]]);
        $plan = app(SyncProgramme::class)->execute($event, $user, $revision->uuid, $nodes);
        $concert = null;
        if (! $competition) {
            $studio = Studio::factory()->create();
            $booking = ConcertBooking::create(['studio_name' => $studio->name, 'studio_id' => $studio->id,
                'contact_name' => 'Director', 'contact_email' => 'director@example.test', 'contact_phone' => '0400000000', 'status' => 'approved']);
            $bookingItem = ConcertBookingItem::create(['concert_booking_id' => $booking->id, 'scheduling_event_id' => $event->id,
                'item_type' => 'concert', 'title' => 'Concert', 'event_date' => '2026-10-08', 'venue_name' => 'Theatre',
                'venue_address' => 'Example street', 'starts_at' => '18:00', 'finishes_at' => '20:00']);
            $concert = Concert::factory()->published()->create(['studio_id' => $studio->id, 'concert_booking_item_id' => $bookingItem->id]);
        }
        $this->actingAsApiUser($user, ['concert-media:upload']);
        $image = imagecreatetruecolor(1200, 800);
        imagefill($image, 0, 0, imagecolorallocate($image, 50, 90, 130));
        ob_start();
        imagejpeg($image, null, 95);
        $original = ob_get_clean();
        unset($image);
        if ($originalPath !== null) {
            $original = file_get_contents($originalPath);
        }
        $reservation = $this->postJson("/api/staff/events/{$event->uuid}/programme/photo-files", [
            'plan_uuid' => $plan->uuid, 'role_uuid' => $role->uuid, 'photos' => [[
                'photo_uuid' => (string) Str::uuid(), 'item_uuid' => $itemUuid, 'file_name' => 'dance.jpg',
                'byte_count' => strlen($original), 'sha256' => hash('sha256', $original), 'is_top_pic' => true,
            ]],
        ])->assertOk()->assertJsonPath('data.processing_version', 1)->json('data.files.0');
        $file = ProgrammePhotoFile::where('uuid', $reservation['uuid'])->firstOrFail();
        $base = "/api/staff/events/{$event->uuid}/programme/photo-files/{$file->uuid}";
        $profile = $this->getJson($base.'/processing-profile')->assertOk()->json('data');

        return compact('event', 'file', 'base', 'profile', 'original', 'user', 'crew', 'role', 'concert', 'plan', 'itemUuid', 'shift');
    }

    private function package(array $f, bool $cover = true): array
    {
        $variants = [];
        $contents = [];
        foreach ($cover ? ['preview', 'thumbnail', 'cover'] : ['preview', 'thumbnail'] as $kind) {
            $edge = $kind === 'preview' ? 1600 : ($kind === 'thumbnail' ? 480 : 600);
            $scale = min(1, $edge / 1200);
            $image = imagecreatetruecolor((int) round(1200 * $scale), (int) round(800 * $scale));
            $source = imagecreatefromstring($f['original']);
            imagecopyresampled($image, $source, 0, 0, 0, 0, imagesx($image), imagesy($image), 1200, 800);
            unset($source);
            $watermark = $kind === 'cover' ? app(MediaWatermarks::class)->galleryCover() : app(PhotoProcessingProfiles::class)->watermark($f['event'], $f['file']);
            app(MediaWatermarkRenderer::class)->apply($image, $watermark);
            ob_start();
            imagejpeg($image, null, 88);
            $contents[$kind] = ob_get_clean();
            $variants[] = ['kind' => $kind, 'byte_count' => strlen($contents[$kind]), 'sha256' => hash('sha256', $contents[$kind]), 'width' => imagesx($image), 'height' => imagesy($image)];
            unset($image);
        }

        return [['schema_version' => 1, 'profile' => $f['profile']['profile'], 'original_sha256' => hash('sha256', $f['original']),
            'original_byte_count' => strlen($f['original']), 'variants' => $variants], $contents];
    }

    private function bytes(string $path, string $bytes): TestResponse
    {
        return $this->call('PUT', $path, [], [], [], $this->transformHeadersToServerVars(['Content-Type' => 'image/jpeg', 'Accept' => 'application/json']), $bytes);
    }

    private function complete(array $f, bool $cover = true): array
    {
        [$body, $contents] = $this->package($f, $cover);
        $this->postJson($f['base'].'/prepared-package', $body)->assertOk()->assertJsonPath('data.status', 'awaiting_variants');
        foreach ($contents as $kind => $bytes) {
            $this->bytes($f['base'].'/prepared-package/'.$kind.'/content', $bytes)->assertOk();
        }
        $this->bytes($f['base'].'/content', $f['original'])->assertOk()->assertJsonPath('data.photo_package.status', 'verified');

        return [$body, $contents];
    }

    public function test_prepared_variants_use_the_durable_disk_and_direct_retries_confirm_the_package(): void
    {
        Storage::fake('remote-derivatives');
        config(['durable-storage.disks.derivatives' => 'remote-derivatives']);
        $f = $this->fixture();
        [, $contents] = $this->complete($f);
        $file = $f['file']->fresh();
        $preview = app(ProgrammePhotoPreview::class)->key($file, 'preview', $f['event']);
        $this->assertSame($contents['preview'], Storage::disk('remote-derivatives')->get($preview));
        Storage::disk('local')->assertMissing($preview);
        $this->postJson($f['base'].'/upload-url')->assertOk()
            ->assertJsonPath('data.receipt.photo_package.status', 'verified')
            ->assertJsonPath('data.receipt.photo_package.file_uuid', $file->uuid);
    }

    public function test_complete_package_reuses_uploaded_previews_preserves_originals_and_retries_without_duplicates(): void
    {
        $f = $this->fixture();
        [$body, $contents] = $this->complete($f);
        $file = $f['file']->fresh();
        $preview = app(ProgrammePhotoPreview::class)->key($file, 'preview', $f['event']);
        $this->assertStringStartsWith('prepared-photo-variants/', $preview);
        $this->assertSame($contents['preview'], Storage::disk('local')->get($preview));
        $this->assertSame($f['original'], Storage::disk('local')->get($file->storage_key));
        $this->postJson($f['base'].'/prepared-package', $body)->assertOk()->assertJsonPath('data.status', 'verified');
        $this->bytes($f['base'].'/content', $f['original'])->assertOk();
        $this->assertDatabaseCount('prepared_photo_packages', 1);
        $this->assertDatabaseCount('programme_photo_files', 1);
        $body['variants'][0]['sha256'] = str_repeat('a', 64);
        $this->postJson($f['base'].'/prepared-package', $body)->assertConflict();
        $this->assertSame($contents['preview'], Storage::disk('local')->get($preview));
    }

    public function test_incomplete_corrupt_or_wrong_dimensions_cannot_verify_the_original(): void
    {
        $f = $this->fixture();
        [$body, $contents] = $this->package($f);
        $this->postJson($f['base'].'/prepared-package', $body)->assertOk();
        $this->bytes($f['base'].'/content', $f['original'])->assertConflict();
        $this->bytes($f['base'].'/prepared-package/thumbnail/content', 'damaged')->assertUnprocessable();
        $this->assertNull(PreparedPhotoPackage::firstOrFail()->verified_at);
        foreach ($contents as $kind => $bytes) {
            $this->bytes($f['base'].'/prepared-package/'.$kind.'/content', $bytes)->assertOk();
        }
        $this->bytes($f['base'].'/content', $f['original'])->assertOk();
        $package = PreparedPhotoPackage::firstOrFail();
        $variants = $package->variants;
        $variants[0]['width'] = 30;
        $package->update(['variants' => $variants]);
        $this->bytes($f['base'].'/content', $f['original'])->assertUnprocessable();
    }

    public function test_p2_prepares_thumbnails_and_previews_but_cannot_supply_covers(): void
    {
        $f = $this->fixture(true, 'p2');
        $this->assertFalse($f['profile']['can_prepare_cover']);
        [$body] = $this->package($f);
        $this->postJson($f['base'].'/prepared-package', $body)->assertUnprocessable();
        $this->complete($f, false);
        $this->assertCount(2, PreparedPhotoPackage::firstOrFail()->variants);
    }

    public function test_profile_and_upload_access_remain_event_and_account_scoped(): void
    {
        $f = $this->fixture();
        $other = SchedulingEvent::create(['name' => 'Other', 'event_type' => 'competition', 'event_date' => '2026-10-08']);
        $this->getJson(str_replace($f['event']->uuid, $other->uuid, $f['base']).'/processing-profile')->assertNotFound();
        $this->actingAsApiUser(User::factory()->create(['type' => 'customer', 'is_admin' => false]), ['concert-media:upload']);
        $this->getJson($f['base'].'/processing-profile')->assertForbidden();
        $this->actingAsApiUser($f['user'], ['programmes:read']);
        $this->getJson($f['base'].'/processing-profile')->assertForbidden();
    }

    public function test_concert_package_uses_concert_watermarks_and_creates_one_private_unreleased_asset(): void
    {
        $f = $this->fixture(false);
        $this->assertSame('tile', $f['profile']['watermark']['mode']);
        [$body, $contents] = $this->complete($f);
        $album = MediaCollection::where('concert_id', $f['concert']->id)->sole();
        $asset = $album->assets()->sole();
        $this->assertSame('private', $album->visibility->value);
        $this->assertNull($album->published_at);
        $this->assertSame($contents['thumbnail'], Storage::disk('local')->get($asset->thumbnail_storage_key));
        $key = app(ConcertPhotoPreview::class)->key($asset, 'preview');
        $this->assertSame($contents['preview'], Storage::disk('local')->get($key));
        $this->bytes($f['base'].'/content', $f['original'])->assertOk();
        $this->assertDatabaseCount('media_assets', 1);
    }

    public function test_backend_can_change_watermark_and_regenerate_without_changing_the_original(): void
    {
        $f = $this->fixture();
        $this->complete($f);
        $file = $f['file']->fresh();
        $old = app(ProgrammePhotoPreview::class)->key($file, 'preview', $f['event']);
        MediaWatermark::where('gallery_type', 'competition')->update(['is_default' => false]);
        MediaWatermark::create(['name' => 'Changed', 'gallery_type' => 'competition', 'mode' => 'text',
            'text' => 'Updated branding', 'is_default' => true, 'is_active' => true, 'created_by_user_id' => $f['user']->id]);
        $new = app(ProgrammePhotoPreview::class)->key($file, 'preview', $f['event']);
        $this->assertNotSame($old, $new);
        $this->assertStringStartsWith('programme-previews/', $new);
        $this->assertSame($f['original'], Storage::disk('local')->get($file->storage_key));
        [$body] = $this->package($f);
        $this->postJson($f['base'].'/prepared-package', $body)->assertConflict();
    }

    public function test_missing_derivative_is_reconciled_and_reuploaded_without_duplicate_original(): void
    {
        $f = $this->fixture();
        [$body, $contents] = $this->complete($f);
        $variant = collect(PreparedPhotoPackage::firstOrFail()->variants)->firstWhere('kind', 'preview');
        Storage::disk('local')->delete($variant['storage_key']); // Only this fake test disk.
        $this->postJson($f['base'].'/prepared-package', $body)->assertOk()->assertJsonPath('data.status', 'awaiting_variants');
        $this->bytes($f['base'].'/prepared-package/preview/content', $contents['preview'])->assertOk()->assertJsonPath('data.status', 'verified');
        $this->assertSame($f['original'], Storage::disk('local')->get($f['file']->fresh()->storage_key));
        $this->assertDatabaseCount('programme_photo_files', 1);
    }

    public function test_required_cover_is_frozen_when_a_star_changes_during_an_interrupted_upload(): void
    {
        $f = $this->fixture();
        [$body, $contents] = $this->package($f);
        $this->postJson($f['base'].'/prepared-package', $body)->assertOk();
        $f['file']->update(['is_top_pic' => false]);
        $this->getJson($f['base'].'/processing-profile')->assertOk()->assertJsonPath('data.required_cover', true);
        $this->postJson($f['base'].'/prepared-package', $body)->assertOk();
        foreach ($contents as $kind => $bytes) {
            $this->bytes($f['base'].'/prepared-package/'.$kind.'/content', $bytes)->assertOk();
        }
        $this->bytes($f['base'].'/content', $f['original'])->assertOk();
    }

    public function test_changed_settings_reject_pending_original_with_only_old_prepared_versions(): void
    {
        $f = $this->fixture();
        [$body, $contents] = $this->package($f);
        $this->postJson($f['base'].'/prepared-package', $body)->assertOk();
        foreach ($contents as $kind => $bytes) {
            $this->bytes($f['base'].'/prepared-package/'.$kind.'/content', $bytes)->assertOk();
        }
        MediaWatermark::where('gallery_type', 'competition')->update(['is_default' => false]);
        MediaWatermark::create(['name' => 'New', 'gallery_type' => 'competition', 'mode' => 'text',
            'text' => 'Changed', 'is_default' => true, 'is_active' => true, 'created_by_user_id' => $f['user']->id]);
        $this->bytes($f['base'].'/content', $f['original'])->assertConflict();
        $this->assertSame('reserved', $f['file']->fresh()->status);
    }

    public function test_p1_top_pic_replaces_an_automatic_p2_fallback_and_manual_parent_choice_remains(): void
    {
        $f = $this->fixture(false, 'p2');
        $this->complete($f, false);
        $album = MediaCollection::where('concert_id', $f['concert']->id)->sole();
        $oldCover = $album->cover_media_asset_id;
        $role = CrewRole::where('code', 'concert-photographer-p1')->firstOrFail();
        $crew = CrewProfile::factory()->create();
        $f['shift']->assignments()->create(['crew_role_id' => $role->id, 'crew_profile_id' => $crew->id, 'status' => 'published']);
        $response = $this->postJson("/api/staff/events/{$f['event']->uuid}/programme/photo-files", [
            'plan_uuid' => $f['plan']->uuid, 'role_uuid' => $role->uuid, 'photos' => [[
                'photo_uuid' => (string) Str::uuid(), 'item_uuid' => $f['itemUuid'], 'file_name' => 'p1.jpg',
                'byte_count' => strlen($f['original']), 'sha256' => hash('sha256', $f['original']), 'is_top_pic' => true,
            ]],
        ])->assertOk()->json('data.files.0');
        $p1 = $f;
        $p1['file'] = ProgrammePhotoFile::where('uuid', $response['uuid'])->firstOrFail();
        $p1['base'] = "/api/staff/events/{$f['event']->uuid}/programme/photo-files/{$p1['file']->uuid}";
        $p1['profile'] = $this->getJson($p1['base'].'/processing-profile')->assertOk()->json('data');
        $this->complete($p1);
        $this->assertNotSame($oldCover, $album->fresh()->cover_media_asset_id);
        $this->assertSame($p1['file']->uuid, $album->fresh()->coverAsset->metadata['programme_photo_file_uuid']);
        $covers = app(AdminTopPics::class);
        $this->assertSame($p1['file']->uuid, $covers->counts()->where('galleries.scheduling_event_id', $f['event']->id)->first()->cover_uuid);
        $covers->chooseCover($f['event'], $f['file']->uuid, $f['user']);
        $this->assertSame($f['file']->uuid, $covers->counts()->where('galleries.scheduling_event_id', $f['event']->id)->first()->cover_uuid);
    }

    public function test_long_text_watermark_artwork_keeps_the_entire_text_instead_of_clipping_it(): void
    {
        $renderer = app(MediaWatermarkRenderer::class);
        $tile = $renderer->textTile(str_repeat('DANCEPRO ', 8));
        $this->assertGreaterThan(240, imagesx($tile));
        $this->assertSame(100, imagesy($tile));
    }

    public function test_export_synthetic_native_processing_contracts_when_requested(): void
    {
        if (! getenv('DANCEPRO_PHOTO_BRIDGE')) {
            $this->markTestSkipped('Optional cross-language local photo rehearsal.');
        }
        foreach ([true, false] as $competition) {
            $f = $this->fixture($competition);
            $directory = storage_path('framework/testing/photo-pipeline/'.($competition ? 'competition' : 'concert'));
            if (! is_dir($directory)) {
                mkdir($directory, 0700, true);
            }
            $profiles = app(PhotoProcessingProfiles::class);
            file_put_contents($directory.'/profile.json', json_encode($f['profile'], JSON_PRETTY_PRINT));
            file_put_contents($directory.'/watermark.png', $profiles->artwork($profiles->watermark($f['event'], $f['file'])));
            file_put_contents($directory.'/cover-watermark.png', $profiles->artwork(app(MediaWatermarks::class)->galleryCover()));
            $this->assertFileExists($directory.'/profile.json');
        }
    }

    public function test_native_packets_are_shared_by_web_and_mobile_and_only_clean_originals_are_downloaded(): void
    {
        if (! getenv('DANCEPRO_PHOTO_BRIDGE')) {
            $this->markTestSkipped('Optional cross-language local photo rehearsal.');
        }
        foreach ([true, false] as $competition) {
            $directory = storage_path('framework/testing/photo-pipeline/'.($competition ? 'competition' : 'concert'));
            $original = file_get_contents($directory.'/original.jpg');
            $descriptor = json_decode(file_get_contents($directory.'/packet.json'), true, flags: JSON_THROW_ON_ERROR);
            $f = $this->fixture($competition, 'p1', $directory.'/original.jpg');
            $this->assertSame($f['profile']['profile'], $descriptor['profile']);
            $this->postJson($f['base'].'/prepared-package', $descriptor)->assertOk();
            foreach ($descriptor['variants'] as $variant) {
                $bytes = file_get_contents($directory.'/'.$variant['kind'].'.jpg');
                $this->bytes($f['base'].'/prepared-package/'.$variant['kind'].'/content', $bytes)->assertOk();
            }
            $this->bytes($f['base'].'/content', $original)->assertOk();
            $file = $f['file']->fresh();
            $asset = $competition ? MediaAsset::factory()->create([
                'media_collection_id' => MediaCollection::factory()->forCompetition($f['event']->id)->create([
                    'media_type' => 'photo', 'name' => 'Synthetic routine', 'metadata' => ['item_uuid' => $f['itemUuid'], 'source' => 'programme_photo_gallery'],
                ])->id,
                'storage_disk' => $file->storage_disk, 'storage_key' => $file->storage_key,
                'original_filename' => 'original.jpg', 'display_name' => 'Synthetic photo',
                'mime_type' => 'image/jpeg', 'media_type' => 'photo', 'status' => 'available', 'is_visible' => true,
                'size_bytes' => strlen($original), 'metadata' => ['programme_photo_file_uuid' => $file->uuid, 'sha256' => $file->sha256],
            ]) : MediaCollection::where('concert_id', $f['concert']->id)->sole()->assets()->sole();
            $asset->collection->update(['status' => 'published', 'visibility' => 'customer', 'published_at' => now()]);
            $before = Storage::disk('local')->allFiles();
            $purchased = app(PurchasedPhotoThumbnail::class);
            foreach (['thumbnail', 'cover'] as $size) {
                ob_start();
                $purchased->response($asset, $size)->sendContent();
                $this->assertSame(file_get_contents($directory.'/'.$size.'.jpg'), ob_get_clean());
            }
            $webPreview = $competition ? app(ProgrammePhotoPreview::class)->key($file, 'preview', $f['event'])
                : app(ConcertPhotoPreview::class)->key($asset, 'preview');
            $this->assertSame(file_get_contents($directory.'/preview.jpg'), Storage::disk('local')->get($webPreview));
            $customer = User::factory()->customer()->create();
            $customer->customerProfile()->create(['registration_source' => 'mobile', 'terms_accepted_at' => now(),
                'privacy_accepted_at' => now(), 'policy_version' => config('customer.policy_version')]);
            if ($competition) {
                CustomerCompetitionRegistration::create([
                    'user_id' => $customer->id, 'scheduling_event_id' => $f['event']->id, 'access_verified_at' => now(),
                ]);
            } else {
                CustomerStudio::create([
                    'user_id' => $customer->id, 'studio_id' => $f['concert']->studio_id, 'access_verified_at' => now(),
                ]);
            }
            $order = Order::factory()->paid()->create(['user_id' => $customer->id]);
            $item = OrderItem::factory()->create([
                'order_id' => $order->id, 'media_collection_id' => $asset->media_collection_id,
                'media_asset_id' => $asset->id, 'item_type' => 'photo', 'snapshot_display_name' => 'Synthetic photo',
            ]);
            $grant = app(ActivateOrderMediaEntitlement::class)->execute($item, 'photo', collect([$asset]));
            $kind = $competition ? 'competition' : 'concert';
            $event = $competition ? $f['event']->uuid : $f['concert']->uuid;
            $this->actingAs($customer, 'web');
            $paid = $this->get(route('customer.purchases.preview', [$grant, $asset]))->assertOk();
            $this->assertSame($original, $paid->streamedContent());
            $this->assertSame(0, OrderMediaAssetDownload::where('media_asset_id', $asset->id)->count());
            $this->actingAsApiUser($customer, [TokenAbility::CustomerMobile->value]);
            $data = $this->getJson('/api/v1/customer/library/'.$kind.'/'.$event)->assertOk()->json('data');
            $photo = collect($data['items'])->firstWhere('uuid', $asset->uuid);
            $this->assertSame($file->sha256, $photo['original_sha256']);
            $thumb = $this->get($photo['thumbnail_url'])->assertOk();
            $this->assertSame(file_get_contents($directory.'/thumbnail.jpg'), $thumb->streamedContent());
            $cover = $this->get('/api/v1/customer/gallery')->assertOk()->json('data.groups.0.albums.0.thumbnail_url');
            $this->assertStringContainsString('size=cover', $cover);
            $this->assertSame(file_get_contents($directory.'/cover.jpg'), $this->get($cover)->assertOk()->streamedContent());
            $this->assertSame($original, $this->get($photo['preview_url'])->assertOk()->streamedContent());
            $this->assertSame(0, OrderMediaAssetDownload::where('media_asset_id', $asset->id)->count());
            $redirect = $this->get($photo['download_url'])->assertRedirect();
            $this->app['auth']->forgetGuards();
            $this->app['auth']->shouldUse('web');
            $this->withHeader('Authorization', '');
            $this->app->instance('env', 'local'); // Rehearse the existing local delivery transport.
            $delivery = $this->get($redirect->headers->get('Location'));
            for ($redirects = 0; $delivery->isRedirection() && $redirects < 4; $redirects++) {
                $delivery = $this->get($delivery->headers->get('Location'));
            }
            $delivery->assertOk();
            $this->assertSame($original, $delivery->streamedContent());
            $this->app->instance('env', 'testing');
            $this->assertSame(1, OrderMediaAssetDownload::where('media_asset_id', $asset->id)->count());
            $this->assertSame(4, count(array_filter(Storage::disk('local')->allFiles(), fn ($key) => str_ends_with($key, '.jpg'))));
            $this->assertSame($before, Storage::disk('local')->allFiles(), 'Displaying all variants must not create another image or cover.');
            file_put_contents($directory.'/app-item.json', json_encode($photo, JSON_PRETTY_PRINT));
        }
    }

    public function test_purchased_thumbnail_and_its_url_refresh_after_watermark_change_without_a_second_cover(): void
    {
        $f = $this->fixture(false);
        [, $contents] = $this->complete($f);
        $asset = MediaCollection::where('concert_id', $f['concert']->id)->sole()->assets()->sole();
        $urls = app(PhotoDeliveryUrls::class);
        $oldUrl = $urls->concert($f['concert'], $asset, 'thumbnail');
        $coverUrl = $urls->concert($f['concert'], $asset, 'cover');
        $asset->collection->update(['media_watermark_id' => MediaWatermark::create([
            'name' => 'Updated', 'gallery_type' => 'concert', 'mode' => 'text', 'text' => 'New brand',
            'is_default' => false, 'is_active' => true, 'created_by_user_id' => $f['user']->id,
        ])->id]);
        $asset->unsetRelation('collection');
        $new = app(PurchasedPhotoThumbnail::class)->response($asset);
        ob_start();
        $new->sendContent();
        $this->assertNotSame($contents['thumbnail'], ob_get_clean());
        $urls = app(PhotoDeliveryUrls::class);
        $this->assertNotSame($oldUrl, $urls->concert($f['concert'], $asset, 'thumbnail'));
        $this->assertSame($coverUrl, $urls->concert($f['concert'], $asset, 'cover'));
        ob_start();
        app(PurchasedPhotoThumbnail::class)->response($asset, 'cover')->sendContent();
        $this->assertSame($contents['cover'], ob_get_clean());
    }
}
