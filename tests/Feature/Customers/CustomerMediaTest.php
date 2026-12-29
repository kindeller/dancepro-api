<?php

namespace Tests\Feature\Customers;

use App\Features\Concerts\Models\Concert;
use App\Features\Concerts\Models\ConcertAccessGrant;
use App\Features\Customers\Models\CustomerCompetitionRegistration;
use App\Features\Customers\Models\CustomerMediaArchive;
use App\Features\Customers\Models\CustomerStudio;
use App\Features\Customers\Services\CustomerPurchasedMedia;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Models\MediaCollection;
use App\Features\Media\Support\MediaType;
use App\Features\Orders\Models\Order;
use App\Features\Orders\Models\OrderItem;
use App\Features\Orders\Services\ActivateOrderMediaEntitlement;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Studios\Models\Studio;
use App\Features\Studios\Models\StudioAccountAccess;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CustomerMediaTest extends TestCase
{
    use RefreshDatabase;

    private function add(string $code = 'studio-test-code')
    {
        if (auth()->id()) {
            foreach (Studio::all() as $studio) {
                CustomerStudio::firstOrCreate(['user_id' => auth()->id(), 'studio_id' => $studio->id], ['access_verified_at' => now()]);
            }
        }

        return $this->post(route('customer.media.concerts.store'), ['concert_code' => $code, 'year' => 2026]);
    }

    public function test_account_wording_and_media_home_cover_competitions_and_concerts(): void
    {
        $this->get(route('customer.register'))->assertOk()->assertSee('concert photos and concert videos');
        $user = User::factory()->customer()->create();
        $event = SchedulingEvent::create(['name' => 'Saved competition', 'event_type' => 'competition', 'event_date' => '2026-09-04']);
        CustomerCompetitionRegistration::create(['user_id' => $user->id, 'scheduling_event_id' => $event->id, 'access_verified_at' => now()]);
        $this->actingAs($user)->get(route('customer.media.index'))->assertOk()->assertSee('My Media')->assertSee('Add media')->assertSee('Saved competition')->assertSee(route('customer.profile.edit'), false)
            ->assertDontSee('<a class="header-back"', false)->assertSee('aria-current="page"', false);
        $this->actingAs(User::factory()->customer()->create())->get(route('customer.media.index'))->assertOk()->assertDontSee('Saved competition');
    }

    public function test_studio_hub_navigation_is_visible_only_with_active_management_access(): void
    {
        $customer = User::factory()->customer()->create();
        $studio = Studio::factory()->create();

        $this->actingAs($customer)->get(route('customer.media.index'))->assertOk()->assertDontSee('Studio Hub');
        StudioAccountAccess::query()->create([
            'studio_id' => $studio->id, 'user_id' => $customer->id, 'email' => $customer->email,
            'role' => 'director', 'status' => 'active', 'activated_at' => now(),
        ]);
        $this->get(route('customer.media.index'))->assertOk()->assertSee('Studio Hub');
    }

    public function test_media_home_separates_recommendations_purchases_and_browsing_access(): void
    {
        $user = User::factory()->customer()->create();
        $other = User::factory()->customer()->create();
        $concert = Concert::factory()->create(['name' => 'Purchased concert']);
        $collection = MediaCollection::factory()->create(['concert_id' => $concert->id, 'media_type' => MediaType::Photo]);
        $paid = Order::factory()->paid()->create(['user_id' => $user->id]);
        OrderItem::factory()->create(['order_id' => $paid->id, 'media_collection_id' => $collection->id, 'media_asset_id' => null]);
        $draft = Order::factory()->create(['user_id' => $other->id]);
        OrderItem::factory()->create(['order_id' => $draft->id, 'media_collection_id' => $collection->id, 'media_asset_id' => null]);

        $this->actingAs($user)->get(route('customer.media.index'))->assertOk()
            ->assertDontSee('id="recommended-heading"', false)
            ->assertSee('My Events')->assertSee('Purchased concert')->assertSee('Add media')
            ->assertDontSee('id="purchased-heading"', false);
        $this->get(route('customer.media.index', ['tab' => 'purchases']))->assertOk()
            ->assertSee('My Gallery')->assertSee('Photos')->assertSee('Videos')->assertSee('Purchased concert')
            ->assertDontSee('Recommended Competition Media')->assertDontSee('id="add-media-heading"', false)
            ->assertDontSee('id="events-heading"', false);
        $this->actingAs($other)->get(route('customer.media.index', ['tab' => 'purchases']))->assertOk()
            ->assertSee('No photos are linked to My Gallery yet.');
    }

    public function test_media_home_links_to_account_wide_favourites_and_cart(): void
    {
        $user = User::factory()->customer()->create();

        $this->actingAs($user)->get(route('customer.media.index'))->assertOk()
            ->assertSee(route('customer.media.favourites'), false)
            ->assertSee(route('customer.media.cart'), false);
        $this->get(route('customer.media.favourites'))->assertOk()
            ->assertSee('Your favourites are empty.')->assertSee('Media saved across all your events.')
            ->assertSee('data-account-shortcuts');
        $this->get(route('customer.media.cart'))->assertOk()
            ->assertSee('Your cart is empty.')->assertSee('Media saved across all your events.')
            ->assertSee('data-account-shortcuts');
    }

    public function test_competition_purchases_from_multiple_orders_merge_into_routine_folders(): void
    {
        Storage::fake('local');
        $user = User::factory()->customer()->create();
        $other = User::factory()->customer()->create();
        $event = SchedulingEvent::create(['name' => 'Regional competition', 'event_type' => 'competition', 'event_date' => '2026-09-04']);
        CustomerCompetitionRegistration::create(['user_id' => $user->id, 'scheduling_event_id' => $event->id,
            'access_verified_at' => now()]);
        $firstCollection = MediaCollection::factory()->forCompetition($event->id)->create(['name' => 'Routine one']);
        $secondCollection = MediaCollection::factory()->forCompetition($event->id)->create(['name' => 'Routine two']);
        $first = MediaAsset::factory()->create(['media_collection_id' => $firstCollection->id, 'display_name' => 'First photo',
            'thumbnail_storage_disk' => 'local', 'thumbnail_storage_key' => 'thumbs/first.jpg']);
        $second = MediaAsset::factory()->create(['media_collection_id' => $secondCollection->id, 'display_name' => 'Second photo',
            'thumbnail_storage_disk' => 'local', 'thumbnail_storage_key' => 'thumbs/second.jpg']);
        Storage::disk('local')->put('thumbs/first.jpg', 'first thumbnail');
        Storage::disk('local')->put('thumbs/second.jpg', 'second thumbnail');
        foreach ([$first, $second, $first] as $asset) {
            $order = Order::factory()->paid()->create(['user_id' => $user->id]);
            OrderItem::factory()->create(['order_id' => $order->id, 'media_collection_id' => $asset->media_collection_id,
                'media_asset_id' => $asset->id]);
        }

        $album = app(CustomerPurchasedMedia::class)->albumForUser($user, 'competition', $event->uuid);
        $this->assertSame(2, $album['assets']->count());
        $this->assertCount(2, $album['folders']);
        $this->assertSame(1, $album['folders']->firstWhere('title', 'Routine one')['assets']->count());
        $this->assertCount(1, app(CustomerPurchasedMedia::class)->forUser($user)['photos']);
        $this->actingAs($user)->get(route('customer.media.index', ['tab' => 'purchases']))->assertOk()->assertSee('View media →')
            ->assertSee(route('customer.media.library.thumbnail', ['kind' => 'competition', 'event' => $event->uuid, 'asset' => $first->uuid]), false);
        $this->get(route('customer.media.library.show', ['kind' => 'competition', 'event' => $event->uuid]))->assertOk()
            ->assertSee('Routine one')->assertSee('Routine two')->assertDontSee('First photo')->assertDontSee('Second photo')
            ->assertDontSee('← My Media');
        $this->get(route('customer.media.library.show', ['kind' => 'competition', 'event' => $event->uuid, 'routine' => $firstCollection->uuid]))->assertOk()
            ->assertSee('Competition routine')->assertSee('Routine one')->assertSee('First photo')->assertDontSee('Second photo');
        $this->get(route('customer.media.library.thumbnail', ['kind' => 'competition', 'event' => $event->uuid, 'asset' => $first->uuid]))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($other)->get(route('customer.media.library.show', ['kind' => 'competition', 'event' => $event->uuid]))->assertNotFound();
    }

    public function test_concert_purchases_show_all_event_photos_without_routine_folders(): void
    {
        $user = User::factory()->customer()->create();
        $concert = Concert::factory()->published()->create(['name' => 'Junior showcase']);
        $opening = MediaCollection::factory()->create(['concert_id' => $concert->id, 'competition_id' => null,
            'name' => '01 Opening routine', 'media_type' => MediaType::Photo]);
        $finale = MediaCollection::factory()->create(['concert_id' => $concert->id, 'competition_id' => null,
            'name' => '12 Finale', 'media_type' => MediaType::Photo]);
        $first = MediaAsset::factory()->create(['media_collection_id' => $opening->id, 'display_name' => 'Opening one']);
        $second = MediaAsset::factory()->create(['media_collection_id' => $opening->id, 'display_name' => 'Opening two']);
        $third = MediaAsset::factory()->create(['media_collection_id' => $finale->id, 'display_name' => 'Finale one']);
        foreach ([$first, $second, $third] as $asset) {
            $order = Order::factory()->paid()->create(['user_id' => $user->id]);
            OrderItem::factory()->create(['order_id' => $order->id, 'media_collection_id' => $asset->media_collection_id,
                'media_asset_id' => $asset->id]);
        }

        $root = route('customer.media.library.show', ['kind' => 'concert', 'event' => $concert->uuid]);
        $this->actingAs($user)->get($root)->assertOk()->assertSee('Junior showcase')
            ->assertDontSee('01 Opening routine')->assertDontSee('12 Finale')->assertSee('Opening one')->assertSee('Opening two')->assertSee('Finale one');
        $this->get(route('customer.media.library.show', ['kind' => 'concert', 'event' => $concert->uuid, 'routine' => $opening->uuid]))->assertOk()
            ->assertSee('Junior showcase')->assertDontSee('01 Opening routine')->assertSee('Opening one')->assertSee('Opening two')->assertSee('Finale one');
    }

    public function test_new_order_entitlement_freezes_the_exact_purchased_photo_set(): void
    {
        $user = User::factory()->customer()->create();
        $event = SchedulingEvent::create(['name' => 'Snapshot competition', 'event_type' => 'competition', 'event_date' => '2026-09-04']);
        CustomerCompetitionRegistration::create(['user_id' => $user->id, 'scheduling_event_id' => $event->id, 'access_verified_at' => now()]);
        $collection = MediaCollection::factory()->forCompetition($event->id)->create(['media_type' => MediaType::Photo]);
        $first = MediaAsset::factory()->create(['media_collection_id' => $collection->id]);
        MediaAsset::factory()->create(['media_collection_id' => $collection->id]);
        $order = Order::factory()->paid()->create(['user_id' => $user->id]);
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'media_collection_id' => $collection->id, 'media_asset_id' => null]);
        app(ActivateOrderMediaEntitlement::class)->execute($item, 'photo', collect([$first]));

        $album = app(CustomerPurchasedMedia::class)->albumForUser($user, 'competition', $event->uuid);
        $this->assertSame([$first->uuid], $album['assets']->pluck('uuid')->all());
        MediaAsset::factory()->create(['media_collection_id' => $collection->id]);
        $album = app(CustomerPurchasedMedia::class)->albumForUser($user, 'competition', $event->uuid);
        $this->assertSame([$first->uuid], $album['assets']->pluck('uuid')->all());
    }

    #[DataProvider('archiveSourceDisks')]
    public function test_download_all_caches_a_shared_competition_archive_and_records_each_asset(string $sourceDisk): void
    {
        Storage::fake('local');
        Storage::fake($sourceDisk);
        Storage::fake('s3_archives');
        config(['durable-storage.disks.archives' => 's3_archives']);
        $user = User::factory()->customer()->create();
        $event = SchedulingEvent::create(['name' => 'Archive competition', 'event_type' => 'competition', 'event_date' => '2026-09-04']);
        CustomerCompetitionRegistration::create(['user_id' => $user->id, 'scheduling_event_id' => $event->id, 'access_verified_at' => now()]);
        $collection = MediaCollection::factory()->forCompetition($event->id)->create(['media_type' => MediaType::Photo]);
        $assets = collect([
            MediaAsset::factory()->create(['media_collection_id' => $collection->id, 'media_type' => MediaType::Photo, 'storage_disk' => $sourceDisk, 'storage_key' => 'originals/one.jpg', 'original_filename' => 'one.jpg', 'size_bytes' => 3]),
            MediaAsset::factory()->create(['media_collection_id' => $collection->id, 'media_type' => MediaType::Photo, 'storage_disk' => $sourceDisk, 'storage_key' => 'originals/two.jpg', 'original_filename' => 'two.jpg', 'size_bytes' => 3]),
        ]);
        Storage::disk($sourceDisk)->put('originals/one.jpg', 'one');
        Storage::disk($sourceDisk)->put('originals/two.jpg', 'two');
        $order = Order::factory()->paid()->create(['user_id' => $user->id]);
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'media_collection_id' => $collection->id, 'media_asset_id' => null]);
        app(ActivateOrderMediaEntitlement::class)->execute($item, 'photo', $assets);

        $routine = ['kind' => 'competition', 'event' => $event->uuid, 'routine' => $collection->uuid];
        $this->actingAs($user)->get(route('customer.media.library.show', $routine))->assertOk()
            ->assertSee(route('customer.media.library.download-all', $routine));

        $url = route('customer.media.library.download-all', ['kind' => 'competition', 'event' => $event->uuid]);
        $this->actingAs($user)->get($url)->assertOk()->assertDownload('archive-competition.zip');
        $this->get($url)->assertOk()->assertDownload('archive-competition.zip');

        $archive = CustomerMediaArchive::sole();
        $this->assertSame('s3_archives', $archive->storage_disk);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open(Storage::disk($archive->storage_disk)->path($archive->storage_key)));
        $this->assertSame('one', $zip->getFromName('one.jpg'));
        $this->assertSame('two', $zip->getFromName('two.jpg'));
        $zip->close();
        $this->assertDatabaseCount('customer_media_archives', 1);
        $this->assertDatabaseHas('customer_media_archives', ['scope' => 'shared', 'asset_count' => 2, 'download_count' => 2]);
        $this->assertDatabaseHas('order_media_asset_downloads', ['media_asset_id' => $assets[0]->id, 'download_count' => 2]);
        $this->assertDatabaseHas('order_media_asset_downloads', ['media_asset_id' => $assets[1]->id, 'download_count' => 2]);
    }

    public static function archiveSourceDisks(): array
    {
        return ['local originals' => ['local'], 'S3 disk abstraction' => ['s3_concerts']];
    }

    public function test_order_history_is_private_and_lists_only_the_customer_orders(): void
    {
        $user = User::factory()->customer()->create();
        $other = User::factory()->customer()->create();
        $mine = Order::factory()->paid()->create(['user_id' => $user->id, 'total_amount' => 4500]);
        $foreign = Order::factory()->paid()->create(['user_id' => $other->id]);
        $this->actingAs($user)->get(route('customer.media.orders.index'))->assertOk()
            ->assertSee('Order '.$mine->displayNumber())->assertSee('$45.00')->assertDontSee('Order '.$foreign->displayNumber())
            ->assertSee('My Media sections')->assertSee('My Gallery')->assertSee('View receipt')
            ->assertSee(route('customer.checkout.show', $mine), false)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('customer.checkout.show', $mine))->assertOk()->assertSee('Order '.$mine->displayNumber());
        $this->get(route('customer.checkout.show', $foreign))->assertNotFound();
    }

    public function test_my_events_combines_verified_studio_photos_and_video_access_once(): void
    {
        $user = User::factory()->customer()->create();
        $studio = Studio::factory()->create();
        $otherStudio = Studio::factory()->create();
        CustomerStudio::create(['user_id' => $user->id, 'studio_id' => $studio->id, 'access_verified_at' => now()]);
        $concert = Concert::factory()->published()->passwordProtected('studio-test-code')->create([
            'name' => 'Studio event for media', 'studio_id' => $studio->id, 'event_date' => '2026-06-01',
            'external_gallery_url' => 'https://photos.example.test/studio-event',
        ]);
        Concert::factory()->published()->create(['name' => 'Other studio event', 'studio_id' => $otherStudio->id,
            'event_date' => '2026-06-01', 'external_gallery_url' => 'https://photos.example.test/other']);

        $this->actingAs($user)->get(route('customer.media.index'))->assertOk()
            ->assertSee('Studio event for media')->assertSee('View event →')
            ->assertSee($concert->galleryForDisplay(), false)->assertDontSee('Other studio event');
        $this->post(route('customer.media.concerts.store'), ['concert_code' => 'studio-test-code', 'year' => 2026])->assertRedirect();
        $response = $this->get(route('customer.media.index'))->assertOk()->assertSee('View event →')
            ->assertSee($concert->galleryForDisplay(), false)->assertDontSee('Other studio event');
        $this->assertSame(1, substr_count($response->getContent(), 'Studio event for media'));
    }

    public function test_recommendation_thumbnail_requires_a_matching_ready_routine(): void
    {
        $event = SchedulingEvent::create(['name' => 'Other competition', 'event_type' => 'competition', 'event_date' => '2026-09-04']);
        $url = route('customer.media.recommendations.thumbnail', ['schedulingEvent' => $event,
            'item' => '00000000-0000-4000-8000-000000000001', 'photo' => '00000000-0000-4000-8000-000000000002']);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->customer()->create())->get($url)->assertNotFound();
    }

    public function test_one_code_adds_multiple_concerts_persistently_without_extending_dates(): void
    {
        $user = User::factory()->customer()->create();
        $first = Concert::factory()->state(['event_date' => '2026-06-01'])->published()->passwordProtected('studio-test-code')->create(['available_until' => now()->addMonth()]);
        $second = Concert::factory()->state(['event_date' => '2026-06-01'])->published()->passwordProtected('studio-test-code')->create(['studio_id' => $first->studio_id]);
        $other = Concert::factory()->state(['event_date' => '2026-06-01'])->published()->passwordProtected('another-code')->create();
        foreach ([$first, $second] as $concert) {
            $videos = MediaCollection::factory()->for($concert)->create(['media_type' => 'video', 'status' => 'published']);
            MediaAsset::factory()->for($videos, 'collection')->create(['media_type' => 'video']);
        }
        $this->actingAs($user);
        $this->add()->assertRedirect(route('customer.media.index', ['tab' => 'gallery']));
        $this->assertDatabaseCount('concert_access_grants', 2);
        $grant = ConcertAccessGrant::where('concert_id', $first->id)->firstOrFail();
        $expires = $grant->expires_at;
        $claimed = $grant->claimed_at;
        $first->update(['available_until' => now()->addMonths(2)]);
        $this->add()->assertRedirect();
        $this->assertDatabaseCount('concert_access_grants', 2);
        $this->assertTrue($expires->equalTo($grant->fresh()->expires_at));
        $this->assertTrue($claimed->equalTo($grant->fresh()->claimed_at));
        $this->assertStringNotContainsString('studio-test-code', json_encode($grant->metadata));
        $this->get(route('customer.media.index'))->assertOk()->assertSee($first->name)->assertSee($second->name)->assertDontSee($other->name)
            ->assertSee('href="'.route('concerts.show', $first).'"', false)
            ->assertSee('href="'.route('concerts.show', $second).'"', false);
        $this->flushSession();
        $this->actingAs($user)->get(route('concerts.show', $first))->assertOk()->assertDontSee('Media is not available yet')->assertDontSee('Unlock concert');
        $this->get(route('concerts.show', $other))->assertOk()->assertSee('Unlock concert');
        $this->actingAs(User::factory()->customer()->create())->get(route('concerts.show', $first))->assertOk()->assertSee('Unlock concert');
    }

    public function test_invalid_unapproved_disabled_expired_and_wrong_codes_cannot_grant_access(): void
    {
        Concert::factory()->state(['event_date' => '2026-06-01'])->awaitingApproval()->passwordProtected('studio-test-code')->create();
        Concert::factory()->state(['event_date' => '2026-06-01'])->published()->disabled()->passwordProtected('studio-test-code')->create();
        Concert::factory()->state(['event_date' => '2026-06-01'])->expired()->passwordProtected('studio-test-code')->create();
        Concert::factory()->state(['event_date' => '2026-06-01'])->published()->passwordProtected('studio-test-code')->create(['available_from' => now()->addDay()]);
        Concert::factory()->state(['event_date' => '2026-06-01'])->published()->passwordProtected('different-code')->create();
        $this->actingAs(User::factory()->customer()->create());
        $this->add()->assertSessionHasErrors('concert_code')->assertSessionMissing('_old_input.concert_code');
        $this->assertDatabaseCount('concert_access_grants', 0);
    }

    public function test_revocation_expiry_and_code_changes_gate_saved_access_and_old_sessions(): void
    {
        $concert = Concert::factory()->state(['event_date' => '2026-06-01'])->published()->passwordProtected('studio-test-code')->create();
        $this->actingAs(User::factory()->customer()->create());
        $this->add()->assertRedirect();
        $grant = ConcertAccessGrant::firstOrFail();
        $concert->update(['access_password_hash' => 'changed-code']);
        $this->withSession(["concert_access.{$concert->uuid}" => true])->get(route('concerts.show', $concert))->assertSee('Unlock concert');
        $this->add('changed-code')->assertRedirect();
        $this->get(route('concerts.show', $concert))->assertDontSee('Unlock concert');
        $grant->update(['status' => 'revoked', 'revoked_at' => now()]);
        $this->add('changed-code')->assertSessionHasErrors('concert_code');
        $this->get(route('concerts.show', $concert))->assertSee('Unlock concert');
        $grant->update(['status' => 'active', 'revoked_at' => null, 'expires_at' => now()->subDay()]);
        $this->add('changed-code')->assertSessionHasErrors('concert_code');
        $this->get(route('concerts.show', $concert))->assertSee('Unlock concert');
        $this->assertDatabaseCount('concert_access_grants', 1);
    }

    public function test_customer_access_routes_allow_active_crew_but_reject_inactive_accounts(): void
    {
        $this->get(route('customer.media.index'))->assertRedirect(route('login'));
        $this->add()->assertRedirect(route('login'));
        $this->actingAs(User::factory()->crew()->create())->get(route('customer.media.index'))->assertOk();
        $this->add()->assertSessionHasErrors('concert_code');
        $this->actingAs(User::factory()->customer()->inactive()->create())->get(route('customer.media.index'))->assertForbidden();
        $this->add()->assertForbidden();
    }
}
