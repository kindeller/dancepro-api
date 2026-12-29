<?php

namespace Tests\Feature\Customers;

use App\Features\Auth\Support\TokenAbility;
use App\Features\Bookings\Models\ConcertBooking;
use App\Features\Bookings\Models\ConcertBookingItem;
use App\Features\Concerts\Models\Concert;
use App\Features\Concerts\Models\ConcertAccessGrant;
use App\Features\Concerts\Models\ConcertFamilyShare;
use App\Features\Customers\Models\CustomerCompetitionRegistration;
use App\Features\Customers\Models\CustomerHelpArticle;
use App\Features\Customers\Models\CustomerInboxNotification;
use App\Features\Customers\Models\CustomerMediaSelection;
use App\Features\Customers\Models\CustomerStudio;
use App\Features\Customers\Services\CompetitionOrderCatalogue;
use App\Features\Customers\Services\PhotoDeliveryUrls;
use App\Features\Families\Services\CustomerFamilies;
use App\Features\Media\Models\ConcertPhotoReleaseGroup;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Models\MediaCollection;
use App\Features\Notifications\Actions\RegisterMobilePushDevice;
use App\Features\Orders\Jobs\PrepareOrderPhotoZip;
use App\Features\Orders\Models\Order;
use App\Features\Orders\Models\OrderItem;
use App\Features\Orders\Services\ActivateOrderMediaEntitlement;
use App\Features\Payments\Models\CustomerCreditTransaction;
use App\Features\Programmes\Services\CompetitionCustomerPreview;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Studios\Models\Studio;
use App\Features\Studios\Models\StudioAccountAccess;
use App\Features\Venues\Models\Venue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerMobileParityApiTest extends TestCase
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

    private function concert(User $user): array
    {
        $concert = Concert::factory()->published()->create();
        CustomerStudio::create(['user_id' => $user->id, 'studio_id' => $concert->studio_id, 'access_verified_at' => now()]);
        $album = MediaCollection::factory()->for($concert)->create(['media_type' => 'photo', 'status' => 'published', 'visibility' => 'customer', 'published_at' => now()]);
        $asset = MediaAsset::factory()->for($album, 'collection')->create(['storage_disk' => 'local', 'storage_key' => 'private/photo.jpg', 'size_bytes' => 10]);
        Storage::fake('local');
        Storage::disk('local')->put($asset->storage_key, 'photo');

        return [$concert, $asset];
    }

    public function test_customer_can_select_favourite_checkout_pay_and_receive_tracked_downloads(): void
    {
        Notification::fake();
        config(['payments.driver' => 'fake']);
        $user = $this->customer();
        [$concert, $asset] = $this->concert($user);
        $this->token($user);
        $path = '/api/v1/customer/concerts/'.$concert->uuid.'/selections';
        $this->postJson($path, ['action' => 'favourite', 'asset_uuid' => $asset->uuid])->assertOk();
        $this->getJson('/api/v1/customer/favourites')->assertOk()->assertJsonPath('data.groups.0.selections.0.asset_uuid', $asset->uuid)
            ->assertJsonPath('data.groups.0.date', $concert->event_date->toDateString())
            ->assertJsonPath('data.groups.0.logo_url', $concert->studio->logoUrl())
            ->assertJsonPath('data.groups.0.principal_price', false)
            ->assertJsonPath('data.groups.0.selections.0.photo_filename', $asset->original_filename)
            ->assertJsonPath('data.groups.0.selections.0.display_amount', null)
            ->assertJsonPath('data.groups.0.selections.0.folder_uuid', $asset->collection->uuid)
            ->assertJsonPath('data.groups.0.selections.0.folder_name', $asset->collection->name);
        $this->postJson($path, ['action' => 'add', 'asset_uuid' => $asset->uuid])->assertOk();
        $this->getJson('/api/v1/customer/cart')->assertOk()->assertJsonPath('data.total_amount', 1000)->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.groups.0.display_subtotal_amount', 1000)
            ->assertJsonPath('data.groups.0.director_discount_amount', 0)
            ->assertJsonPath('data.groups.0.selections.0.amount', 1000)
            ->assertJsonPath('data.groups.0.selections.0.display_amount', 1000)
            ->assertJsonPath('data.groups.0.selections.0.photo_filename', $asset->original_filename)
            ->assertJsonPath('data.groups.0.selections.0.folder_uuid', $asset->collection->uuid)
            ->assertJsonPath('data.groups.0.selections.0.folder_name', $asset->collection->name);
        $group = 'concert:'.$concert->studio->uuid;
        $this->postJson('/api/v1/customer/checkout', [])->assertUnprocessable();
        $response = $this->postJson('/api/v1/customer/checkout', ['cart_groups' => [$group]])->assertCreated()->assertJsonMissingPath('data.delivery_message');
        $uuid = $response->json('data.uuid');
        $key = (string) Str::uuid();
        $pay = '/api/v1/customer/orders/'.$uuid.'/test-payment';
        $this->postJson($pay, ['idempotency_key' => $key, 'outcome' => 'approved'])->assertOk()->assertJsonPath('data.status', 'paid');
        $this->postJson($pay, ['idempotency_key' => $key, 'outcome' => 'approved'])->assertOk();
        $this->assertDatabaseCount('payment_attempts', 1);
        $fulfilment = $this->getJson('/api/v1/customer/orders/'.$uuid.'/fulfilment')->assertOk()->assertJsonCount(1, 'data.downloads.items');
        $url = $fulfilment->json('data.downloads.items.0.download_url');
        $this->get($url)->assertRedirect();
        $this->assertDatabaseCount('order_media_asset_downloads', 1);
        $this->getJson('/api/v1/customer/cart')->assertOk()->assertJsonPath('data.total_amount', 0);
        $this->token($this->customer());
        $this->getJson('/api/v1/customer/orders/'.$uuid.'/fulfilment')->assertNotFound();
        $this->getJson($url)->assertNotFound();
    }

    public function test_concert_selection_ownership_matches_duplicate_purchase_rules(): void
    {
        $user = $this->customer();
        [$concert, $asset] = $this->concert($user);
        $this->token($user);
        $path = '/api/v1/customer/concerts/'.$concert->uuid.'/selections';
        $this->postJson($path, ['action' => 'favourite', 'asset_uuid' => $asset->uuid])->assertOk();
        $this->postJson($path, ['action' => 'add', 'asset_uuid' => $asset->uuid])->assertOk();
        foreach (['favourites', 'cart'] as $mode) {
            $this->getJson('/api/v1/customer/'.$mode)->assertOk()->assertJsonPath('data.groups.0.selections.0.is_owned', false)
                ->assertJsonPath('data.groups.0.selections.0.can_add', true);
        }
        $order = Order::factory()->create(['user_id' => $user->id]);
        OrderItem::factory()->create(['order_id' => $order->id, 'media_asset_id' => $asset->id]);
        $this->getJson('/api/v1/customer/favourites')->assertOk()->assertJsonPath('data.groups.0.selections.0.is_owned', false);
        $order->update(['status' => 'paid', 'paid_at' => now()]);
        foreach (['favourites', 'cart'] as $mode) {
            $this->getJson('/api/v1/customer/'.$mode)->assertOk()->assertJsonPath('data.groups.0.selections.0.is_owned', true)
                ->assertJsonPath('data.groups.0.selections.0.can_add', false)
                ->assertJsonPath('data.groups.0.studio_uuid', $concert->studio->uuid)
                ->assertJsonPath('data.groups.0.studio_name', $concert->studio->name);
        }
        $this->postJson($path, ['action' => 'add', 'asset_uuid' => $asset->uuid])->assertUnprocessable();
    }

    public function test_mobile_shopping_preserves_principal_display_prices_and_director_discount(): void
    {
        $user = $this->customer();
        [$concert, $asset] = $this->concert($user);
        $concert->studio->update(['contact_email' => $user->email]);
        $second = Concert::factory()->published()->create(['studio_id' => $concert->studio_id]);
        $album = MediaCollection::factory()->for($second)->create(['media_type' => 'photo', 'status' => 'published', 'visibility' => 'customer', 'published_at' => now()]);
        $other = MediaAsset::factory()->for($album, 'collection')->create(['original_filename' => null, 'display_name' => 'Photo filename fallback']);
        $this->token($user);
        foreach ([[$concert, $asset], [$second, $other]] as [$event, $photo]) {
            $path = '/api/v1/customer/concerts/'.$event->uuid.'/selections';
            $this->postJson($path, ['action' => 'favourite', 'asset_uuid' => $photo->uuid])->assertOk();
            $this->postJson($path, ['action' => 'add', 'asset_uuid' => $photo->uuid])->assertOk();
        }
        $cart = $this->getJson('/api/v1/customer/cart')->assertOk()->assertJsonCount(1, 'data.groups')
            ->assertJsonPath('data.groups.0.principal_price', true)->assertJsonPath('data.groups.0.subtotal_amount', 200)
            ->assertJsonPath('data.groups.0.display_subtotal_amount', 2000)->assertJsonPath('data.groups.0.director_discount_amount', 1800)
            ->assertJsonPath('data.groups.0.discount_amount', 0)->assertJsonPath('data.groups.0.total_amount', 200);
        foreach ($cart->json('data.groups.0.selections') as $selection) {
            $this->assertSame(100, $selection['amount']);
            $this->assertSame(1000, $selection['display_amount']);
        }
        $selected = collect($cart->json('data.groups.0.selections'))->firstWhere('asset_uuid', $other->uuid);
        $this->assertSame('Photo filename fallback', $selected['photo_filename']);
        $favourites = $this->getJson('/api/v1/customer/favourites')->assertOk()->assertJsonCount(2, 'data.groups');
        foreach ($favourites->json('data.groups') as $group) {
            $this->assertTrue($group['principal_price']);
            $this->assertSame(100, $group['subtotal_amount']);
            $this->assertSame(1000, $group['display_subtotal_amount']);
            $this->assertSame(900, $group['director_discount_amount']);
            $this->assertSame(1000, $group['selections'][0]['display_amount']);
        }
    }

    public function test_test_payment_is_disabled_when_real_provider_is_not_ready(): void
    {
        config(['payments.driver' => 'disabled']);
        $user = $this->customer();
        $order = Order::factory()->create(['user_id' => $user->id]);
        $this->token($user);
        $this->postJson('/api/v1/customer/orders/'.$order->uuid.'/test-payment', ['idempotency_key' => Str::uuid(), 'outcome' => 'approved'])->assertStatus(503);
        $this->assertDatabaseCount('payment_attempts', 0);
    }

    public function test_expired_downloads_return_gone_and_cannot_be_redirected_to_a_web_session(): void
    {
        $user = $this->customer();
        [$concert, $asset] = $this->concert($user);
        $order = Order::factory()->paid()->create(['user_id' => $user->id]);
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'media_collection_id' => $asset->media_collection_id, 'media_asset_id' => $asset->id]);
        $entitlement = app(ActivateOrderMediaEntitlement::class)->execute($item, 'photo', collect([$asset]));
        $entitlement->update(['expires_at' => now()->subDay()]);
        $this->token($user);
        $this->getJson('/api/v1/customer/purchases/'.$entitlement->uuid.'/assets/'.$asset->uuid.'/download')->assertGone();
        $this->assertDatabaseCount('order_media_asset_downloads', 0);
        $this->postJson('/api/v1/customer/messages', ['type' => 'download_reactivation', 'entitlement_uuid' => $entitlement->uuid, 'subject' => 'Download help', 'message' => 'Please reactivate'])->assertCreated();
    }

    public function test_notifications_are_private_and_read_marking_is_owner_scoped(): void
    {
        $user = $this->customer();
        $notification = CustomerInboxNotification::create(['user_id' => $user->id, 'source_key' => 'test:'.Str::uuid(), 'subject' => 'Photos ready', 'body' => 'Welcome', 'occurred_at' => now()]);
        $this->token($user);
        $this->getJson('/api/v1/customer/notifications')->assertOk()->assertJsonPath('data.counts.notifications', 1)->assertJsonPath('data.items.0.title', 'Photos ready');
        $this->token($this->customer());
        $this->postJson('/api/v1/customer/notifications/'.$notification->uuid.'/read')->assertNotFound();
        $this->token($user);
        $this->postJson('/api/v1/customer/notifications/'.$notification->uuid.'/read')->assertOk()->assertJsonPath('data.counts.notifications', 0);
    }

    public function test_support_uses_public_ids_and_other_accounts_cannot_read_or_reply(): void
    {
        $user = $this->customer();
        $this->token($user);
        $response = $this->postJson('/api/v1/customer/messages', ['type' => 'general', 'subject' => 'My photos', 'message' => 'Please help'])->assertCreated()->assertJsonPath('data.messages.0.body', 'Please help');
        $uuid = $response->json('data.uuid');
        $this->postJson('/api/v1/customer/messages/'.$uuid.'/replies', ['message' => 'Thank you'])->assertOk()->assertJsonCount(2, 'data.messages');
        $this->getJson('/api/v1/customer/messages')->assertOk()->assertJsonPath('data.items.0.uuid', $uuid);
        $this->token($this->customer());
        $this->getJson('/api/v1/customer/messages/'.$uuid)->assertNotFound();
        $this->postJson('/api/v1/customer/messages/'.$uuid.'/replies', ['message' => 'Not mine'])->assertNotFound();
        $order = Order::factory()->paid()->create(['user_id' => $user->id]);
        $this->postJson('/api/v1/customer/messages', ['type' => 'general', 'order_uuid' => $order->uuid, 'subject' => 'Private', 'message' => 'Not mine'])->assertNotFound();
    }

    public function test_family_read_and_change_reuse_manager_permissions_without_invitation_secrets(): void
    {
        Notification::fake();
        $user = $this->customer();
        $this->token($user);
        $this->getJson('/api/v1/customer/family')->assertOk()->assertJsonPath('data.is_manager', true);
        $this->postJson('/api/v1/customer/family', ['action' => 'save', 'first_name' => 'Dancer', 'last_name' => 'Test', 'is_dancer' => true, 'can_view_media' => false, 'can_purchase' => false])->assertOk()->assertJsonCount(2, 'data.members')->assertJsonMissingPath('data.members.1.invitation_hash');

        $this->getJson('/api/v1/customer/profile')->assertOk()->assertJsonCount(1, 'data.dancers');
    }

    public function test_help_only_returns_published_articles_and_records_feedback(): void
    {
        $user = $this->customer();
        $this->token($user);
        $article = CustomerHelpArticle::create(['slug' => 'downloads-test', 'title' => 'Downloads', 'category' => 'Orders', 'body' => 'Download from My Gallery parity-test-phrase', 'summary' => 'Help', 'keywords' => 'photos', 'is_published' => true, 'sort_order' => 1]);
        CustomerHelpArticle::create(['slug' => 'draft-test', 'summary' => '', 'title' => 'Draft', 'category' => 'Orders', 'body' => 'Private', 'is_published' => false]);
        $this->getJson('/api/v1/customer/help?q=parity-test-phrase')->assertOk()->assertJsonCount(1, 'data.articles')->assertJsonPath('data.articles.0.uuid', $article->uuid);
        $this->postJson('/api/v1/customer/help/'.$article->uuid.'/feedback', ['helpful' => true])->assertOk();
        $this->assertDatabaseHas('customer_help_article_feedback', ['customer_help_article_id' => $article->id, 'user_id' => $user->id, 'helpful' => true]);
    }

    public function test_customer_push_registration_and_removal_is_owner_scoped(): void
    {
        $user = $this->customer();
        $this->token($user);
        $response = $this->postJson('/api/v1/customer/push-devices', ['installation_id' => Str::uuid(), 'platform' => 'ios', 'push_token' => 'test-token', 'environment' => 'development', 'app_version' => '1.0', 'device_name' => 'Test phone'])->assertOk();
        $uuid = $response->json('data.id');
        $this->assertStringNotContainsString('test-token', $response->getContent());
        $this->token($this->customer());
        $this->deleteJson('/api/v1/customer/push-devices/'.$uuid)->assertNotFound();
        $this->token($user);
        $this->deleteJson('/api/v1/customer/push-devices/'.$uuid)->assertOk();
    }

    public function test_studio_hub_and_review_keep_studio_and_initial_email_gates(): void
    {
        $user = $this->customer();
        $studio = Studio::factory()->create();
        $event = SchedulingEvent::create(['studio_id' => $studio->id, 'name' => 'Junior concert', 'event_type' => 'concert', 'event_date' => '2026-12-01']);
        $this->token($user);
        $this->getJson('/api/v1/customer/studios/'.$studio->uuid.'/hub')->assertForbidden();
        StudioAccountAccess::create(['studio_id' => $studio->id, 'user_id' => $user->id, 'email' => $user->email, 'role' => 'director', 'status' => 'active']);
        $this->getJson('/api/v1/customer/studios/'.$studio->uuid.'/hub')->assertOk()->assertJsonPath('data.events.0.title', 'Junior concert');
        $pending = $event->studioFiles()->create([
            'kind' => 'studio_video', 'status' => 'received', 'scan_status' => 'pending', 'is_current' => false,
            'disk' => 'local', 'storage_key' => 'studio/pending.mp4', 'original_name' => 'pending.mp4',
            'mime_type' => 'video/mp4', 'size_bytes' => 12, 'uploaded_by_user_id' => $user->id,
        ]);
        $this->getJson('/api/v1/customer/studios/'.$studio->uuid.'/events/'.$event->uuid)->assertOk()
            ->assertJsonPath('data.files.0.scan_status', 'pending')
            ->assertJsonPath('data.files.0.available', false)
            ->assertJsonPath('data.files.0.download_url', null);
        $this->getJson(route('api.v1.customer.studio-files.download', $pending))->assertStatus(409);
        $this->getJson('/api/v1/customer/studio-review/'.$event->uuid)->assertOk()->assertJsonPath('data.review_available', false)->assertJsonPath('data.videos', []);
        $this->postJson('/api/v1/customer/studio-review/'.$event->uuid.'/release', ['revision' => 0, 'batch_uuid' => Str::uuid()])->assertUnprocessable();
        $this->token($this->customer());
        $this->getJson('/api/v1/customer/studio-review/'.$event->uuid)->assertForbidden();
    }

    public function test_concert_photo_gallery_includes_pricing_and_native_photo_urls(): void
    {
        $user = $this->customer();
        [$concert, $asset] = $this->concert($user);
        $this->token($user);
        $this->getJson('/api/v1/customer/concerts/'.$concert->uuid.'/photos?folder='.$asset->collection->uuid)->assertOk()->assertJsonPath('data.commerce.products.0.amount', 1000)->assertJsonPath('data.photos.0.uuid', $asset->uuid);
    }

    public function test_concert_cards_groups_and_albums_include_covers_counts_and_direct_ownership(): void
    {
        $user = $this->customer();
        [$concert, $asset] = $this->concert($user);
        $asset->update(['metadata' => ['is_top_pic' => true]]);
        $other = MediaAsset::factory()->for($asset->collection, 'collection')->create();
        MediaAsset::factory()->for($asset->collection, 'collection')->create(['is_visible' => false]);
        $group = ConcertPhotoReleaseGroup::create(['studio_id' => $concert->studio_id, 'name' => 'Concert photos', 'released_at' => now()]);
        $group->collections()->attach($asset->collection);
        $unreleased = MediaCollection::factory()->for($concert)->create(['media_type' => 'photo', 'status' => 'draft', 'published_at' => null]);
        MediaAsset::factory()->for($unreleased, 'collection')->create(['sort_order' => 0, 'metadata' => ['is_top_pic' => true]]);
        $group->collections()->attach($unreleased);
        $order = Order::factory()->paid()->create(['user_id' => $user->id]);
        OrderItem::factory()->create(['order_id' => $order->id, 'media_collection_id' => $asset->media_collection_id, 'media_asset_id' => $asset->id]);
        $unpaid = Order::factory()->create(['user_id' => $user->id]);
        OrderItem::factory()->create(['order_id' => $unpaid->id, 'media_collection_id' => $asset->media_collection_id, 'media_asset_id' => $other->id]);
        $this->token($user);
        $cover = app(PhotoDeliveryUrls::class)->concert($concert, $asset, 'cover');
        $this->getJson('/api/v1/customer/media')->assertOk()->assertJsonPath('data.events.0.event.thumbnail_url', $cover);
        $path = '/api/v1/customer/concerts/'.$concert->uuid.'/photos';
        $this->getJson($path)->assertOk()->assertJsonPath('data.children.0.kind', 'album')
            ->assertJsonPath('data.children.0.uuid', $asset->collection->uuid)
            ->assertJsonPath('data.children.0.photo_count', 2)->assertJsonPath('data.children.0.thumbnail_url', $cover);
        $this->getJson($path.'?group='.$group->uuid)->assertOk()->assertJsonPath('data.children.0.kind', 'album')->assertJsonPath('data.children.0.photo_count', 2)->assertJsonPath('data.children.0.thumbnail_url', $cover);
        $this->getJson($path.'?folder='.$asset->collection->uuid)->assertOk()->assertJsonPath('data.photos.0.is_owned', true)->assertJsonPath('data.photos.1.is_owned', false)->assertJsonPath('data.photo_count', 2);
        $this->postJson('/api/v1/customer/concerts/'.$concert->uuid.'/selections', ['action' => 'add', 'asset_uuid' => $asset->uuid])->assertUnprocessable();
        $this->token($this->customer());
        $this->getJson($path)->assertForbidden();
        $this->getJson($cover)->assertForbidden();
    }

    public function test_shared_release_batch_does_not_replace_each_concerts_own_gallery(): void
    {
        $user = $this->customer();
        [$junior, $juniorPhoto] = $this->concert($user);
        $junior->update(['name' => 'Junior Concert']);
        $senior = Concert::factory()->published()->create(['studio_id' => $junior->studio_id, 'name' => 'Senior Concert']);
        $rehearsal = Concert::factory()->published()->create(['studio_id' => $junior->studio_id, 'name' => 'Dress Rehearsal']);
        $booking = ConcertBooking::create(['studio_id' => $junior->studio_id, 'studio_name' => 'Test studio',
            'contact_name' => 'Director', 'contact_email' => 'director@example.test', 'contact_phone' => '0400000000']);
        $item = ConcertBookingItem::create(['concert_booking_id' => $booking->id, 'item_type' => 'dress_rehearsal',
            'venue_name' => 'Test venue', 'venue_address' => 'Test address', 'event_date' => '2026-12-30', 'starts_at' => '09:00', 'finishes_at' => '12:00']);
        $rehearsal->update(['concert_booking_item_id' => $item->id]);
        $albums = collect([$juniorPhoto->collection]);
        foreach ([$junior, $senior, $rehearsal] as $event) {
            $album = MediaCollection::factory()->for($event)->create(['media_type' => 'photo', 'status' => 'published',
                'visibility' => 'customer', 'published_at' => now(), 'name' => $event->name.' album']);
            MediaAsset::factory()->for($album, 'collection')->count($event->isDressRehearsal() ? 2 : 1)->create();
            $albums->push($album);
        }
        $videoAlbum = MediaCollection::factory()->for($senior)->create(['media_type' => 'video', 'status' => 'published']);
        MediaAsset::factory()->for($videoAlbum, 'collection')->create(['media_type' => 'video']);
        $group = ConcertPhotoReleaseGroup::create(['studio_id' => $junior->studio_id, 'name' => 'All concerts released together', 'released_at' => now()]);
        $group->collections()->attach($albums->pluck('id'));
        $this->token($user);
        $path = '/api/v1/customer/concerts/'.$junior->uuid.'/photos';
        $this->getJson($path)->assertOk()->assertJsonCount(2, 'data.children')->assertJsonCount(0, 'data.photos')
            ->assertJsonPath('data.group_uuid', null)->assertJsonPath('data.children.0.kind', 'album')
            ->assertJsonPath('data.children.0.event.uuid', $junior->uuid)->assertJsonPath('data.children.1.event.uuid', $junior->uuid)
            ->assertJsonPath('data.event.studio_uuid', $junior->studio->uuid)->assertJsonPath('data.children.0.event.studio_name', $junior->studio->name)
            ->assertJsonPath('data.photo_count', 2);
        $seniorAlbum = $albums->firstWhere('concert_id', $senior->id);
        $this->getJson('/api/v1/customer/concerts/'.$senior->uuid.'/photos')->assertOk()->assertJsonCount(1, 'data.children')
            ->assertJsonPath('data.children.0.uuid', $seniorAlbum->uuid)->assertJsonPath('data.children.0.event.uuid', $senior->uuid);
        $this->getJson('/api/v1/customer/concerts/'.$rehearsal->uuid.'/photos')->assertOk()->assertJsonCount(0, 'data.children')
            ->assertJsonCount(2, 'data.photos')->assertJsonPath('data.photo_count', 2)->assertJsonPath('data.has_video', false);
        $this->getJson($path.'?group='.$group->uuid)->assertOk()->assertJsonCount(4, 'data.children')
            ->assertJsonPath('data.group_uuid', $group->uuid);
        $this->getJson($path.'?group='.$group->uuid.'&folder='.$seniorAlbum->uuid)->assertOk()
            ->assertJsonPath('data.event.uuid', $senior->uuid)->assertJsonPath('data.event.title', 'Senior Concert')
            ->assertJsonPath('data.selected.event.studio_uuid', $senior->studio->uuid)
            ->assertJsonPath('data.event.date', $senior->event_date->toDateString())
            ->assertJsonPath('data.requested_event.uuid', $junior->uuid)->assertJsonPath('data.selected.event.uuid', $senior->uuid)
            ->assertJsonPath('data.has_video', true)->assertJsonPath('data.video_url', route('api.v1.customer.concerts.show', $senior));
        $this->assertSame(4, $group->collections()->count());
        $this->assertSame($junior->id, $juniorPhoto->fresh()->collection->concert_id);
        $this->token($this->customer());
        $this->getJson($path.'?group='.$group->uuid)->assertForbidden();
    }

    public function test_external_photo_gallery_is_disclosed_only_to_authorised_studio_customers_and_native_takes_precedence(): void
    {
        $user = $this->customer();
        $concert = Concert::factory()->published()->create(['external_gallery_url' => 'https://gallery.example.test/concert']);
        CustomerStudio::create(['user_id' => $user->id, 'studio_id' => $concert->studio_id, 'access_verified_at' => now()]);
        $this->token($user);
        $this->getJson('/api/v1/customer/media')->assertOk()->assertJsonPath('data.events.0.photo_gallery.type', 'external')->assertJsonPath('data.events.0.photo_gallery.external_url', 'https://gallery.example.test/concert');
        $path = '/api/v1/customer/concerts/'.$concert->uuid.'/photos';
        $this->getJson($path)->assertOk()->assertJsonPath('data.photo_gallery.type', 'external')->assertJsonPath('data.children', [])->assertJsonPath('data.photo_count', null)->assertJsonPath('data.commerce', null);
        MediaCollection::factory()->for($concert)->create(['media_type' => 'photo', 'status' => 'published', 'visibility' => 'customer', 'published_at' => now()]);
        $this->getJson($path)->assertOk()->assertJsonPath('data.photo_gallery.type', 'native')->assertJsonPath('data.photo_gallery.external_url', null);
        $this->token($this->customer());
        $this->getJson($path)->assertForbidden();
        $this->assertStringNotContainsString('gallery.example.test', $this->getJson('/api/v1/customer/media')->assertOk()->getContent());
    }

    public function test_family_capabilities_follow_manager_and_linked_account_identity_rules(): void
    {
        $manager = $this->customer();
        $member = $this->customer();
        $family = app(CustomerFamilies::class)->ensure($manager);
        $linked = $family->members()->create(['user_id' => $member->id, 'first_name' => 'Old name', 'email' => $member->email, 'status' => 'active', 'accepted_at' => now(), 'can_view_media' => true]);
        $family->members()->create(['first_name' => 'Dancer', 'status' => 'dancer', 'is_dancer' => true]);
        $this->token($manager);
        $this->getJson('/api/v1/customer/family')->assertOk()->assertJsonPath('data.capabilities.can_add_member', true)
            ->assertJsonPath('data.members.0.capabilities.can_edit_permissions', false)
            ->assertJsonPath('data.members.1.first_name', $member->first_name)
            ->assertJsonPath('data.members.1.capabilities.can_edit_identity', false)
            ->assertJsonPath('data.members.1.capabilities.can_edit_permissions', true)
            ->assertJsonPath('data.members.1.capabilities.can_remove', true)
            ->assertJsonPath('data.members.1.capabilities.can_invite', false)
            ->assertJsonPath('data.members.2.capabilities.can_edit_identity', true);
        $this->token($member);
        $this->getJson('/api/v1/customer/family')->assertOk()->assertJsonPath('data.capabilities.can_leave', true)->assertJsonPath('data.capabilities.can_invite', false)->assertJsonPath('data.members.1.capabilities.can_edit_permissions', false);
        $this->postJson('/api/v1/customer/family', ['action' => 'remove', 'member_uuid' => $linked->uuid])->assertForbidden();
    }

    public function test_account_credit_is_available_in_cents_and_is_not_shared_between_accounts(): void
    {
        $user = $this->customer();
        $other = $this->customer();
        CustomerCreditTransaction::create(['user_id' => $user->id, 'amount' => 2500, 'kind' => 'reward_credit', 'note' => 'API fixture']);
        CustomerCreditTransaction::create(['user_id' => $other->id, 'amount' => 5000, 'kind' => 'reward_credit', 'note' => 'Other account']);
        $this->token($user);
        $this->getJson('/api/v1/customer/media')->assertOk()->assertJsonPath('data.account_credit.balance_amount', 2500)->assertJsonPath('data.account_credit.currency', 'AUD');
        $this->getJson('/api/v1/customer/profile')->assertOk()->assertJsonPath('data.account_credit.balance_amount', 2500);
        $this->token($other);
        $this->getJson('/api/v1/customer/media')->assertOk()->assertJsonPath('data.account_credit.balance_amount', 5000);
    }

    public function test_hundred_photo_order_has_paginated_downloads_and_idempotent_zip_preparation(): void
    {
        Queue::fake();
        $user = $this->customer();
        [$concert, $first] = $this->concert($user);
        $assets = collect([$first])->concat(MediaAsset::factory()->count(99)->for($first->collection, 'collection')->create(['size_bytes' => 10, 'storage_disk' => 'local']));
        $order = Order::factory()->paid()->create(['user_id' => $user->id]);
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'media_collection_id' => $first->media_collection_id, 'media_asset_id' => null]);
        app(ActivateOrderMediaEntitlement::class)->execute($item, 'photo', $assets);
        $this->token($user);
        $path = '/api/v1/customer/orders/'.$order->uuid;
        $response = $this->getJson($path.'/fulfilment')->assertOk()->assertJsonPath('data.downloads.total', 100)->assertJsonCount(50, 'data.downloads.items')->assertJsonPath('data.zip_parts.0.file_count', 100);
        $this->getJson($path.'/fulfilment?downloads_page=2')->assertOk()->assertJsonCount(50, 'data.downloads.items');
        $key = $response->json('data.zip_parts.0.key');
        $this->postJson($path.'/photo-zips/'.$key)->assertAccepted()->assertJsonPath('data.zip_parts.0.state', 'queued');
        $this->postJson($path.'/photo-zips/'.$key)->assertAccepted();
        Queue::assertPushed(PrepareOrderPhotoZip::class, 1);
        $this->getJson($path.'/photo-zips/'.$key.'/download')->assertConflict();
        $this->token($this->customer());
        $this->postJson($path.'/photo-zips/'.$key)->assertNotFound();
    }

    public function test_family_member_may_view_shared_photos_but_not_the_owners_orders_or_purchase_without_permission(): void
    {
        $owner = $this->customer();
        $member = $this->customer();
        $family = app(CustomerFamilies::class)->ensure($owner);
        $family->members()->create(['user_id' => $member->id, 'email' => $member->email, 'first_name' => 'Member', 'last_name' => 'Test', 'status' => 'active', 'can_view_media' => true, 'can_purchase' => false]);
        [$concert, $asset] = $this->concert($owner);
        $order = Order::factory()->paid()->create(['user_id' => $owner->id]);
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'media_collection_id' => $asset->media_collection_id, 'media_asset_id' => $asset->id]);
        $entitlement = app(ActivateOrderMediaEntitlement::class)->execute($item, 'photo', collect([$asset]));
        $this->token($member);
        $this->getJson('/api/v1/customer/library/concert/'.$concert->uuid)->assertOk()->assertJsonPath('data.items.0.uuid', $asset->uuid);
        $this->get('/api/v1/customer/purchases/'.$entitlement->uuid.'/assets/'.$asset->uuid.'/download')->assertRedirect();
        $this->getJson('/api/v1/customer/orders/'.$order->uuid)->assertNotFound();
        $this->postJson('/api/v1/customer/checkout', ['cart_groups' => ['concert:'.$concert->studio->uuid]])->assertUnprocessable()->assertJsonValidationErrors('payment');
        $this->postJson('/api/v1/customer/family', ['action' => 'remove', 'member_uuid' => $family->members()->where('user_id', $owner->id)->first()->uuid])->assertForbidden();
    }

    public function test_concert_family_shares_cannot_be_renewed_or_revoked_by_another_account(): void
    {
        $owner = $this->customer();
        $concert = Concert::factory()->published()->create(['access_password_hash' => 'concert-code']);
        ConcertAccessGrant::factory()->create(['user_id' => $owner->id, 'concert_id' => $concert->id, 'source' => 'password', 'expires_at' => null, 'metadata' => ['code_fingerprint' => hash('sha256', $concert->access_password_hash)]]);
        $album = MediaCollection::factory()->for($concert)->create(['media_type' => 'video', 'status' => 'published']);
        $asset = MediaAsset::factory()->for($album, 'collection')->create(['media_type' => 'video']);
        $this->token($owner);
        $path = '/api/v1/customer/concerts/'.$concert->uuid.'/family-sharing';
        $response = $this->postJson($path, ['recipient_name' => 'Family', 'recipient_email' => 'family@example.test', 'assets' => [$asset->uuid], 'terms' => true])->assertCreated()->assertJsonPath('data.shares.0.videos.0.download_count', 0);
        $uuid = $response->json('data.shares.0.uuid');
        $this->assertStringNotContainsString('player_hash', $response->getContent());
        $this->token($this->customer());
        $this->postJson($path.'/'.$uuid.'/renew')->assertNotFound();
        $this->deleteJson($path.'/'.$uuid)->assertNotFound();
        $this->token($owner);
        $this->deleteJson($path.'/'.$uuid)->assertOk();
        $this->assertNotNull(ConcertFamilyShare::where('uuid', $uuid)->first()->revoked_at);
    }

    public function test_mobile_email_changes_validate_the_bearer_accounts_current_password(): void
    {
        Notification::fake();
        $user = $this->customer();
        $this->token($user);
        $data = ['action' => 'details', 'first_name' => 'Customer', 'last_name' => 'Test', 'preferred_name' => 'Customer', 'phone' => '0400000000', 'email' => 'new-address@example.test'];
        $this->postJson('/api/v1/customer/profile', $data + ['current_password' => 'wrong'])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->postJson('/api/v1/customer/profile', $data + ['current_password' => 'password'])->assertOk();
        $this->assertNotSame('new-address@example.test', $user->fresh()->email);
    }

    public function test_customer_push_installations_are_separate_from_crew_even_for_the_same_account(): void
    {
        $user = $this->customer();
        $installation = (string) Str::uuid();
        $data = ['installation_id' => $installation, 'platform' => 'ios', 'push_token' => 'crew-token', 'environment' => 'development', 'app_version' => '1.0', 'device_name' => 'Phone'];
        $crew = app(RegisterMobilePushDevice::class)->execute($user, $data);
        $this->token($user);
        $this->postJson('/api/v1/customer/push-devices', array_replace($data, ['push_token' => 'customer-token']))->assertOk();
        $this->assertDatabaseCount('mobile_push_devices', 2);
        $this->deleteJson('/api/v1/customer/push-devices/'.$crew->uuid)->assertNotFound();
        $this->assertSame('crew-token', $crew->fresh()->push_token);
    }

    public function test_studio_booking_drafts_are_scoped_and_detect_stale_versions(): void
    {
        $user = $this->customer();
        $studio = Studio::factory()->create();
        StudioAccountAccess::create(['studio_id' => $studio->id, 'user_id' => $user->id, 'email' => $user->email, 'role' => 'director', 'status' => 'active']);
        $this->token($user);
        $path = '/api/v1/customer/studios/'.$studio->uuid;
        $response = $this->postJson($path.'/booking-draft', ['studio_name' => $studio->name, 'contact_name' => $user->name])->assertOk()->assertJsonPath('data.draft.version', 1);
        $uuid = $response->json('data.draft.uuid');
        $this->postJson($path.'/booking-draft', ['draft_uuid' => $uuid, 'draft_version' => 0])->assertUnprocessable();
        $this->getJson($path.'/bookings')->assertOk()->assertJsonPath('data.draft.uuid', $uuid);
        $this->token($this->customer());
        $this->getJson($path.'/bookings')->assertForbidden();
    }

    public function test_competition_shopping_date_range_uses_all_scheduled_days(): void
    {
        $user = $this->customer();
        $event = SchedulingEvent::create(['name' => 'Multi-date competition', 'event_type' => 'competition', 'event_date' => '2026-11-05']);
        CustomerCompetitionRegistration::create(['user_id' => $user->id, 'scheduling_event_id' => $event->id, 'access_verified_at' => now()]);
        $itemUuid = (string) Str::uuid();
        CustomerMediaSelection::create(['user_id' => $user->id, 'scheduling_event_id' => $event->id, 'product' => 'routine_video',
            'selection_key' => 'routine_video:'.$itemUuid, 'item_uuid' => $itemUuid, 'in_cart' => true, 'is_favourite' => true]);
        $gallery = ['selected' => ['uuid' => $itemUuid, 'kind' => 'item', 'label' => 'Selected routine'], 'breadcrumbs' => [],
            'photos' => new LengthAwarePaginator([(object) ['uuid' => (string) Str::uuid()]], 1, 48)];
        $this->mock(CompetitionCustomerPreview::class)->shouldReceive('browse')->andReturn($gallery);
        // Create later dates first and include two shifts on the same date.
        foreach ([['2026-11-15', 'afternoon'], ['2026-11-08', 'morning'], ['2026-11-15', 'morning'], ['2026-11-06', 'morning'], [null, 'afternoon']] as [$date, $period]) {
            $event->shifts()->create(['shift_date' => $date, 'period' => $period]);
        }
        $this->token($user);
        foreach (['cart', 'favourites'] as $mode) {
            $this->getJson('/api/v1/customer/'.$mode)->assertOk()->assertJsonPath('data.groups.0.event_uuid', $event->uuid)
                ->assertJsonPath('data.groups.0.date', '2026-11-05')
                ->assertJsonPath('data.groups.0.date_range', ['start' => '2026-11-06', 'end' => '2026-11-15']);
        }
        $event->shifts()->create(['shift_date' => '2026-12-02', 'period' => 'morning']);
        $this->getJson('/api/v1/customer/cart')->assertOk()->assertJsonPath('data.groups.0.date_range.end', '2026-12-02');
        $event->shifts()->delete();
        foreach (['cart', 'favourites'] as $mode) {
            $this->getJson('/api/v1/customer/'.$mode)->assertOk()
                ->assertJsonPath('data.groups.0.date_range', ['start' => '2026-11-05', 'end' => '2026-11-05']);
        }
        $event->shifts()->create(['shift_date' => '2026-11-09', 'period' => 'morning']);
        $this->getJson('/api/v1/customer/favourites')->assertOk()
            ->assertJsonPath('data.groups.0.date_range', ['start' => '2026-11-09', 'end' => '2026-11-09']);
    }

    public function test_competition_video_is_orderable_with_released_photos_and_pending_details_only_follow_payment(): void
    {
        Notification::fake();
        config(['payments.driver' => 'fake']);
        $user = $this->customer();
        $event = SchedulingEvent::create(['name' => 'Competition', 'event_type' => 'competition', 'event_date' => today()]);
        CustomerCompetitionRegistration::create(['user_id' => $user->id, 'scheduling_event_id' => $event->id, 'access_verified_at' => now()]);
        $uuid = (string) Str::uuid();
        $photoUuid = (string) Str::uuid();
        $album = MediaCollection::factory()->forCompetition($event->id)->create(['media_type' => 'photo']);
        $asset = MediaAsset::factory()->for($album, 'collection')->create();
        $gallery = ['title' => $event->name, 'eventCode' => 'TEST1026', 'selected' => ['uuid' => $uuid, 'kind' => 'item', 'label' => '01 Dancer'],
            'breadcrumbs' => [], 'children' => [], 'photos' => new LengthAwarePaginator([(object) ['uuid' => $photoUuid]], 1, 48), 'coverUrl' => null];
        $this->mock(CompetitionCustomerPreview::class)->shouldReceive('browse')->andReturn($gallery);
        $this->mock(CompetitionOrderCatalogue::class)->shouldReceive('readyRoutine')->andReturn(['collection' => $album, 'assets' => collect([$asset])]);
        $this->token($user);
        $this->getJson('/api/v1/customer/competitions/'.$event->uuid.'?folder='.$uuid)->assertOk()->assertJsonPath('data.commerce.products.1.can_order', true)->assertJsonPath('data.commerce.products.1.amount', 1800)->assertJsonMissingPath('data.commerce.products.1.pending');
        $this->postJson('/api/v1/customer/competitions/'.$event->uuid.'/selections', ['product' => 'routine_video', 'item_uuid' => $uuid, 'action' => 'add'])->assertOk();
        $this->getJson('/api/v1/customer/cart')->assertOk()->assertJsonPath('data.total_amount', 1800)->assertJsonPath('data.groups.0.selections.0.item_uuid', $uuid)
            ->assertJsonPath('data.groups.0.principal_price', false)->assertJsonPath('data.groups.0.director_discount_amount', 0)
            ->assertJsonPath('data.groups.0.display_subtotal_amount', 1800)->assertJsonPath('data.groups.0.selections.0.display_amount', 1800)
            ->assertJsonPath('data.groups.0.selections.0.photo_filename', null);
        $response = $this->postJson('/api/v1/customer/checkout', ['cart_groups' => ['competition:'.$event->uuid]])->assertCreated()->assertJsonMissingPath('data.items.items.0.pending');
        $orderUuid = $response->json('data.uuid');
        $this->postJson('/api/v1/customer/orders/'.$orderUuid.'/test-payment', ['idempotency_key' => Str::uuid(), 'outcome' => 'approved'])->assertOk()->assertJsonPath('data.items.items.0.pending', true)->assertJsonCount(0, 'data.downloads.items');
        $this->getJson('/api/v1/customer/orders/'.$orderUuid)->assertOk()->assertJsonPath('data.items.0.entitlements.0.state', 'preparing');
    }

    public function test_native_concert_delivery_checks_access_before_using_browser_session_helpers(): void
    {
        $user = $this->customer();
        $concert = Concert::factory()->published()->create(['access_password_hash' => 'code']);
        $album = MediaCollection::factory()->for($concert)->create(['media_type' => 'video', 'status' => 'published']);
        $asset = MediaAsset::factory()->for($album, 'collection')->create(['media_type' => 'video']);
        $this->token($user);
        $prefix = '/api/v1/customer/concerts/'.$concert->uuid.'/media/'.$asset->uuid;
        $this->getJson($prefix.'/playback')->assertForbidden();
        $this->getJson($prefix.'/download')->assertForbidden();
        $this->getJson('/api/v1/customer/concerts/'.$concert->uuid.'/programme')->assertForbidden();
    }

    public function test_studio_booking_submission_uses_public_event_types_and_does_not_expose_internal_records(): void
    {
        Notification::fake();
        $user = $this->customer();
        $studio = Studio::factory()->create();
        StudioAccountAccess::create(['studio_id' => $studio->id, 'user_id' => $user->id, 'email' => $user->email, 'role' => 'director', 'status' => 'active']);
        $venue = Venue::create(['name' => 'Hall', 'address_line_1' => '1 Example Road']);
        $this->token($user);
        $path = '/api/v1/customer/studios/'.$studio->uuid.'/bookings';
        $config = $this->getJson($path)->assertOk();
        $types = $config->json('data.event_types');
        $this->assertNotEmpty($types);
        $data = ['studio_name' => $studio->name, 'contact_name' => $user->name, 'contact_email' => $user->email, 'contact_phone' => '0400000000',
            'wants_concert_photography' => false, 'wants_concert_videography' => false, 'accepted_requirements' => ['accurate', 'portrait_space', 'no_personal_backdrop_photos'],
            'items' => [['item_type' => 'dress_rehearsal', 'event_type_uuid' => $types[0]['uuid'], 'title' => 'Spring portraits', 'venue_uuid' => $venue->uuid, 'event_date' => today()->addMonth()->toDateString(), 'starts_at' => '16:00', 'finishes_at' => '18:00']]];
        $response = $this->postJson($path, $data)->assertCreated()->assertJsonPath('data.submitted.details.items.0.title', 'Spring portraits');
        $this->assertStringNotContainsString('event_type_definition_id', $response->getContent());
        $this->getJson($path.'/'.$response->json('data.uuid'))->assertOk();
        $this->postJson($path, ['items' => ['invalid']])->assertUnprocessable();
    }
}
