<?php

namespace Tests\Feature\Customers;

use App\Features\Concerts\Models\Concert;
use App\Features\Concerts\Models\ConcertAccessGrant;
use App\Features\Customers\Models\CustomerCompetitionRegistration;
use App\Features\Customers\Services\CustomerGallery;
use App\Features\Customers\Services\CustomerPurchasedMedia;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Models\MediaCollection;
use App\Features\Orders\Models\Order;
use App\Features\Orders\Models\OrderItem;
use App\Features\Orders\Services\ActivateOrderMediaEntitlement;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerGalleryTest extends TestCase
{
    use RefreshDatabase;

    private function purchase(User $user, MediaCollection $collection, string $type = 'photo', ?string $routine = null): array
    {
        $asset = MediaAsset::factory()->create(['media_collection_id' => $collection->id, 'media_type' => $type,
            'storage_disk' => 'local', 'storage_key' => Str::uuid().'.jpg', 'thumbnail_storage_disk' => 'local',
            'thumbnail_storage_key' => Str::uuid().'.jpg', 'size_bytes' => 10]);
        Storage::disk('local')->put($asset->storage_key, 'clean original');
        Storage::disk('local')->put($asset->thumbnail_storage_key, 'watermarked thumbnail');
        $order = Order::factory()->paid()->create(['user_id' => $user->id]);
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'item_type' => $type,
            'media_collection_id' => $collection->id, 'media_asset_id' => $asset->id, 'metadata' => ['item_uuid' => $routine]]);
        $access = app(ActivateOrderMediaEntitlement::class)->execute($item, $type, collect([$asset]));

        return [$asset, $access];
    }

    public function test_studio_sections_combine_years_and_added_videos_without_showing_unowned_photos(): void
    {
        Storage::fake('local');
        $user = User::factory()->customer()->create();
        $first = Concert::factory()->published()->create(['name' => 'Junior 2025', 'event_date' => '2025-12-01']);
        $second = Concert::factory()->published()->create(['studio_id' => $first->studio_id, 'name' => 'Senior 2026', 'event_date' => '2026-12-01']);
        $videoCollection = MediaCollection::factory()->for($second)->create(['media_type' => 'video', 'status' => 'published']);
        MediaAsset::factory()->for($videoCollection, 'collection')->create(['media_type' => 'video']);
        $collection = MediaCollection::factory()->create(['concert_id' => $first->id, 'competition_id' => null, 'media_type' => 'photo']);
        [$asset, $access] = $this->purchase($user, $collection);
        $foreign = MediaAsset::factory()->create(['media_collection_id' => $collection->id, 'display_name' => 'Unpurchased photo']);
        ConcertAccessGrant::create(['concert_id' => $second->id, 'user_id' => $user->id, 'source' => 'admin_support', 'status' => 'active']);
        $purchases = app(CustomerPurchasedMedia::class)->forUser($user);
        $groups = app(CustomerGallery::class)->groups($user, $purchases, ['photos' => [], 'videos' => []]);
        $this->assertCount(1, $groups);
        $this->assertSame($first->studio->name, $groups[0]['title']);
        $this->assertSame(['Senior 2026', 'Junior 2025'], $groups[0]['albums']->pluck('title')->all());
        $this->assertSame(['videos'], $groups[0]['albums'][0]['types']);
        $this->assertSame(['photos'], $groups[0]['albums'][1]['types']);
        $response = $this->actingAs($user)->get(route('customer.media.index', ['tab' => 'gallery']))->assertOk()
            ->assertSee('My Gallery')->assertSee('purchased-all-tab')->assertSee('Senior 2026')->assertSee('Junior 2025')
            ->assertSee(route('concerts.show', $second), false);
        $this->assertDoesNotMatchRegularExpression('/<details[^>]*\bopen\b[^>]*data-gallery-group|<details[^>]*data-gallery-group[^>]*\bopen\b/', $response->getContent());
        $this->get(route('customer.media.library.show', ['kind' => 'concert', 'event' => $first->uuid]))->assertOk()
            ->assertSee('data-gallery-preview')->assertSee(route('customer.purchases.preview', [$access, $asset]), false)
            ->assertDontSee($foreign->display_name);
        $this->get(route('customer.media.library.show', ['kind' => 'concert', 'event' => $second->uuid]))->assertOk()
            ->assertSee('Stream &amp; download this video', false);
        $this->get(route('concerts.show', $second))->assertOk();
    }

    public function test_photo_access_does_not_create_video_buttons_without_a_released_video(): void
    {
        Storage::fake('local');
        $user = User::factory()->customer()->create();
        $concert = Concert::factory()->published()->create();
        $photos = MediaCollection::factory()->for($concert)->create(['media_type' => 'photo']);
        $this->purchase($user, $photos);
        ConcertAccessGrant::create(['concert_id' => $concert->id, 'user_id' => $user->id,
            'source' => 'order', 'status' => 'active']);
        $videos = MediaCollection::factory()->for($concert)->create(['media_type' => 'video', 'status' => 'published']);
        $asset = MediaAsset::factory()->for($videos, 'collection')->create(['media_type' => 'video', 'is_visible' => false]);
        $album = route('customer.media.library.show', ['kind' => 'concert', 'event' => $concert->uuid]);
        $this->actingAs($user)->get($album)->assertOk()->assertDontSee('Stream &amp; download this video', false);
        $this->get(route('customer.media.index', ['tab' => 'gallery']))->assertOk()
            ->assertDontSee(route('concerts.show', $concert), false);
        $asset->update(['is_visible' => true]);
        $this->get($album)->assertOk()->assertSee('Stream &amp; download this video', false);
        $videos->update(['status' => 'draft']);
        $this->get($album)->assertOk()->assertDontSee('Stream &amp; download this video', false);
    }

    public function test_competition_album_merges_photo_and_video_components_of_a_routine_and_filters_media(): void
    {
        Storage::fake('local');
        $user = User::factory()->customer()->create();
        $event = SchedulingEvent::create(['name' => 'Regional comp', 'event_type' => 'competition', 'event_date' => '2026-09-04']);
        CustomerCompetitionRegistration::create(['user_id' => $user->id, 'scheduling_event_id' => $event->id, 'access_verified_at' => now()]);
        $routine = (string) Str::uuid();
        $photos = MediaCollection::factory()->forCompetition($event->id)->create(['name' => 'Solo one', 'media_type' => 'photo']);
        $videos = MediaCollection::factory()->forCompetition($event->id)->create(['name' => 'Solo one video', 'media_type' => 'video']);
        [$photo] = $this->purchase($user, $photos, 'photo', $routine);
        [$video] = $this->purchase($user, $videos, 'video', $routine);
        $groups = app(CustomerGallery::class)->groups($user, app(CustomerPurchasedMedia::class)->forUser($user), ['photos' => [], 'videos' => []]);
        $this->assertCount(1, $groups[0]['albums']);
        $this->assertEqualsCanonicalizing(['photos', 'videos'], $groups[0]['albums'][0]['types']);
        $this->assertSame('4 Sep 2026', $groups[0]['date']);
        $params = ['kind' => 'competition', 'event' => $event->uuid, 'routine' => $routine];
        $this->actingAs($user)->get(route('customer.media.library.show', $params + ['media' => 'photos']))->assertOk()
            ->assertSee($photo->display_name)->assertDontSee($video->display_name);
        $this->get(route('customer.media.library.show', $params + ['media' => 'videos']))->assertOk()
            ->assertSee($video->display_name)->assertDontSee($photo->display_name);
    }

    public function test_clean_preview_reuses_original_without_logging_download_and_rechecks_access(): void
    {
        Storage::fake('local');
        $user = User::factory()->customer()->create();
        $collection = MediaCollection::factory()->create(['media_type' => 'photo']);
        [$asset, $access] = $this->purchase($user, $collection);
        $url = route('customer.purchases.preview', [$access, $asset]);
        $this->actingAs($user)->get($url)->assertOk()->assertStreamedContent('clean original')->assertHeader('Cache-Control', 'no-store, private');
        $otherAsset = MediaAsset::factory()->create(['media_collection_id' => $collection->id]);
        $this->get(route('customer.purchases.preview', [$access, $otherAsset]))->assertNotFound();
        $this->assertDatabaseCount('order_media_asset_downloads', 0);
        $this->assertSame(0, $access->fresh()->download_count);
        $this->actingAs(User::factory()->customer()->create())->get($url)->assertNotFound();
        $access->update(['expires_at' => now()->subSecond()]);
        $this->actingAs($user)->get($url)->assertStatus(410);
        $access->update(['expires_at' => now()->addDay(), 'revoked_at' => now()]);
        $this->get($url)->assertNotFound();
    }
}
