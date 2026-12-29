<?php

namespace Tests\Feature\Customers;

use App\Features\Auth\Support\TokenAbility;
use App\Features\Concerts\Models\Concert;
use App\Features\Concerts\Models\ConcertAccessGrant;
use App\Features\Concerts\Models\ConcertCodeGroup;
use App\Features\Concerts\Support\ConcertMediaPath;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Models\MediaCollection;
use App\Features\Media\Models\MediaUpload;
use App\Features\Orders\Models\Order;
use App\Features\Orders\Models\OrderItem;
use App\Features\Orders\Models\OrderMediaEntitlement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerMobileVideoSaveTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): User
    {
        $user = User::factory()->customer()->create();
        $user->customerProfile()->create(['registration_source' => 'mobile', 'terms_accepted_at' => now(),
            'privacy_accepted_at' => now(), 'policy_version' => config('customer.policy_version')]);

        return $user;
    }

    private function token(User $user): void
    {
        Auth::forgetGuards();
        $this->withToken($user->createToken('customer-mobile:test', [TokenAbility::CustomerMobile->value])->plainTextToken);
    }

    private function video(): array
    {
        Storage::fake('local');
        $user = $this->customer();
        $concert = Concert::factory()->published()->create();
        $grant = ConcertAccessGrant::factory()->create(['concert_id' => $concert->id, 'user_id' => $user->id]);
        $collection = MediaCollection::factory()->for($concert)->create(['media_type' => 'video', 'status' => 'published', 'visibility' => 'customer', 'published_at' => now()]);
        $asset = MediaAsset::factory()->for($collection, 'collection')->create(['media_type' => 'video', 'storage_disk' => 'local',
            'storage_key' => 'original.mp4', 'size_bytes' => 1000, 'mime_type' => 'video/mp4', 'verified_at' => now()]);
        Storage::disk('local')->put($asset->storage_key, str_repeat('o', 1000));
        $key = app(ConcertMediaPath::class)->fallbackVideo($asset);
        Storage::disk('local')->put($key, 'small video');
        $upload = MediaUpload::create(['media_asset_id' => $asset->id, 'user_id' => $user->id, 'kind' => 'single_batch', 'status' => 'completed',
            'idempotency_key' => (string) Str::uuid(), 'storage_disk' => 'local', 'completed_at' => now(),
            'files' => [['relative_path' => 'stream/fallback.mp4', 'storage_key' => $key, 'content_type' => 'video/mp4',
                'size_bytes' => 11, 'checksum_sha256' => base64_encode(hash('sha256', 'small video', true))]]]);
        $this->token($user);
        $url = route('api.v1.customer.concerts.mobile-version', [$concert, $asset]);

        return [$user, $concert, $asset, $grant, $upload, $url];
    }

    private function input(array $descriptor): array
    {
        return ['idempotency_key' => (string) Str::uuid(), 'version' => $descriptor['version'],
            'checksum_sha256' => $descriptor['checksum_sha256'], 'size_bytes' => $descriptor['size_bytes'], 'complete' => true];
    }

    public function test_complete_cached_mobile_version_can_be_saved_without_retransfer_and_retries_are_idempotent(): void
    {
        [, $concert, $asset, , , $url] = $this->video();
        $descriptor = $this->getJson($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.kind', 'mobile_mp4')->assertJsonPath('data.size_bytes', 11)
            ->assertJsonMissingPath('data.disk')->assertJsonMissingPath('data.key')->json('data');
        $content = $this->get($descriptor['content_url'])->assertOk();
        $this->assertSame('small video', file_get_contents($content->baseResponse->getFile()->getPathname()));
        $input = $this->input($descriptor);
        $first = $this->postJson($descriptor['save_url'], $input)->assertCreated()
            ->assertJsonPath('data.transfer_required', false)->assertJsonPath('data.offline_expires_at', null)->assertHeaderMissing('Location');
        $this->postJson($descriptor['save_url'], $input)->assertOk()->assertJsonPath('data.uuid', $first->json('data.uuid'));
        $this->assertDatabaseCount('customer_mobile_media_saves', 1);
        $this->assertDatabaseCount('download_links', 0);
        $this->assertDatabaseCount('order_media_asset_downloads', 0);
        $this->getJson(route('api.v1.customer.concerts.show', $concert))->assertOk()->assertJsonPath('data.videos.0.mobile_version_url', $url)
            ->assertJsonPath('data.event.studio_uuid', $concert->studio->uuid)->assertJsonPath('data.event.studio_name', $concert->studio->name);
        $this->assertSame(1000, $asset->fresh()->size_bytes);
    }

    public function test_download_intent_works_after_streaming_ends_without_reopening_streaming(): void
    {
        [, $concert, , $grant, , $url] = $this->video();
        $group = ConcertCodeGroup::create(['studio_id' => $concert->studio_id, 'year' => now()->year,
            'name' => 'Released seven months ago', 'code_hash' => 'unused-test-hash', 'released_at' => now()->subMonths(7)]);
        $concert->forceFill(['concert_code_group_id' => $group->id])->save();
        $grant->forceFill(['source' => 'password', 'concert_code_group_id' => $group->id])->save();
        $this->getJson($url)->assertForbidden();
        $this->getJson($url.'?intent=invalid')->assertUnprocessable();
        $descriptor = $this->getJson($url.'?intent=download')->assertOk()->assertJsonPath('data.intent', 'download')
            ->assertJsonPath('data.can_stream', false)->assertJsonPath('data.can_save', true)->json('data');
        $this->get($descriptor['content_url'])->assertOk()->assertHeader('Content-Disposition', 'attachment; filename=dancepro-mobile-video.mp4');
        $this->getJson(str_replace('intent=download', 'intent=stream', $descriptor['content_url']))->assertForbidden();
        $this->postJson($descriptor['save_url'], $this->input($descriptor))->assertCreated();
        $grant->update(['revoked_at' => now()]);
        $this->getJson($url.'?intent=download')->assertForbidden();
        $this->getJson($descriptor['content_url'])->assertForbidden();
        $grant->update(['revoked_at' => null]);
        $group->update(['released_at' => now()->subMonths(13)]);
        $this->getJson($url.'?intent=download')->assertForbidden();
        $this->assertDatabaseCount('customer_mobile_media_saves', 1);
    }

    public function test_registered_competition_rendition_uses_the_configured_private_competition_disk(): void
    {
        [$user, , $asset, , $upload] = $this->video();
        $disk = config('media.competition_disk');
        config(['filesystems.disks.'.$disk.'.driver' => 'local']);
        Storage::fake($disk);
        Storage::disk($disk)->put($upload->files[0]['storage_key'], 'small video');
        $asset->update(['storage_disk' => $disk]);
        $upload->update(['storage_disk' => $disk]);
        $order = Order::factory()->paid()->create(['user_id' => $user->id]);
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'media_asset_id' => $asset->id]);
        $entitlement = OrderMediaEntitlement::create(['order_item_id' => $item->id, 'media_type' => 'video', 'ready_at' => now(), 'expires_at' => now()->addMonth()]);
        $entitlement->assets()->attach($asset);
        $descriptor = $this->getJson(route('api.v1.customer.gallery.mobile-version', [$entitlement->uuid, $asset, 'intent' => 'download']))->assertOk()->json('data');
        $this->get($descriptor['content_url'])->assertOk();
        $this->postJson($descriptor['save_url'], $this->input($descriptor))->assertCreated();
    }

    public function test_cached_save_rechecks_concert_access_even_for_an_existing_receipt(): void
    {
        [$user, $concert, $asset, $grant, , $url] = $this->video();
        $descriptor = $this->getJson($url)->assertOk()->json('data');
        $input = $this->input($descriptor);
        $this->postJson($descriptor['save_url'], $input)->assertCreated();
        $this->token($this->customer());
        $this->postJson($descriptor['save_url'], $input)->assertForbidden();
        $this->getJson($descriptor['content_url'])->assertForbidden();
        $this->token($user);
        $other = Concert::factory()->published()->create();
        ConcertAccessGrant::factory()->create(['concert_id' => $other->id, 'user_id' => $user->id]);
        $this->postJson(route('api.v1.customer.concerts.mobile-version.save', [$other, $asset]), $input)->assertNotFound();
        $grant->update(['expires_at' => now()->subMinute()]);
        $this->postJson($descriptor['save_url'], $input)->assertForbidden();
        $grant->update(['expires_at' => now()->addDay(), 'revoked_at' => now()]);
        $this->postJson($descriptor['save_url'], $input)->assertForbidden();
        $this->assertDatabaseCount('customer_mobile_media_saves', 1);
    }

    public function test_partial_wrong_and_stale_versions_cannot_be_saved(): void
    {
        [, , $asset, , $upload, $url] = $this->video();
        $descriptor = $this->getJson($url)->assertOk()->json('data');
        $input = $this->input($descriptor);
        $this->postJson($descriptor['save_url'], array_replace($input, ['complete' => false]))->assertUnprocessable();
        $this->postJson($descriptor['save_url'], array_replace($input, ['size_bytes' => 10]))->assertConflict();
        $this->postJson($descriptor['save_url'], array_replace($input, ['checksum_sha256' => base64_encode(str_repeat('x', 32))]))->assertConflict();
        $this->postJson($descriptor['save_url'], array_replace($input, ['version' => str_repeat('a', 64)]))->assertConflict();
        $file = $upload->files[0];
        $upload->replicate()->fill(['idempotency_key' => (string) Str::uuid(), 'uuid' => (string) Str::uuid()])->save();
        $this->postJson($descriptor['save_url'], $input)->assertConflict();
        Storage::disk('local')->put($file['storage_key'], 'partial');
        $this->getJson($url)->assertNotFound();
        Storage::disk('local')->delete($file['storage_key']);
        $this->postJson($descriptor['save_url'], $input)->assertNotFound();
        $this->assertDatabaseCount('customer_mobile_media_saves', 0);
    }

    public function test_unverified_mobile_files_and_originals_are_not_silently_promoted(): void
    {
        [, , $asset, , $upload, $url] = $this->video();
        $upload->update(['status' => 'pending']);
        $this->getJson($url)->assertNotFound();
        $upload->update(['status' => 'completed']);
        $asset->update(['verified_at' => null]);
        $this->getJson($url)->assertNotFound();
        $asset->update(['verified_at' => now(), 'storage_key' => app(ConcertMediaPath::class)->fallbackVideo($asset)]);
        $this->getJson($url)->assertNotFound();
        $this->assertDatabaseCount('customer_mobile_media_saves', 0);
    }

    public function test_purchased_video_saves_use_paid_entitlements_and_preserve_original_download_counts(): void
    {
        [$user, , $asset] = $this->video();
        $order = Order::factory()->paid()->create(['user_id' => $user->id]);
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'media_asset_id' => $asset->id]);
        $entitlement = OrderMediaEntitlement::create(['order_item_id' => $item->id, 'media_type' => 'video', 'ready_at' => now(), 'expires_at' => now()->addMonth()]);
        $entitlement->assets()->attach($asset);
        $url = route('api.v1.customer.gallery.mobile-version', [$entitlement->uuid, $asset]);
        $descriptor = $this->getJson($url)->assertOk()->json('data');
        $input = $this->input($descriptor);
        $this->postJson($descriptor['save_url'], $input)->assertCreated();
        $this->assertSame(0, $entitlement->fresh()->download_count);
        // The same operation key cannot be reused through a different access context.
        $concert = $asset->collection->concert;
        $concertDescriptor = $this->getJson(route('api.v1.customer.concerts.mobile-version', [$concert, $asset]))->assertOk()->json('data');
        $this->postJson($concertDescriptor['save_url'], $input)->assertConflict();
        $this->token($this->customer());
        $this->postJson($descriptor['save_url'], $input)->assertNotFound();
        $this->token($user);
        $entitlement->update(['expires_at' => now()->subMinute()]);
        $this->postJson($descriptor['save_url'], $input)->assertGone();
        $entitlement->update(['expires_at' => now()->addMonth(), 'revoked_at' => now()]);
        $this->postJson($descriptor['save_url'], $input)->assertNotFound();
        $entitlement->update(['revoked_at' => null]);
        $order->update(['status' => 'draft', 'paid_at' => null]);
        $this->postJson($descriptor['save_url'], $input)->assertNotFound();
        $this->assertDatabaseCount('customer_mobile_media_saves', 1);
    }
}
