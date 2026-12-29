<?php

namespace Tests\Feature\Customers;

use App\Features\Auth\Support\TokenAbility;
use App\Features\Concerts\Models\Concert;
use App\Features\Customers\Models\CustomerCompetitionRegistration;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Models\MediaCollection;
use App\Features\Orders\Models\Order;
use App\Features\Orders\Models\OrderItem;
use App\Features\Orders\Services\ActivateOrderMediaEntitlement;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerMobileLibraryApiTest extends TestCase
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

    private function purchase(User $user): array
    {
        Storage::fake('local');
        $concert = Concert::factory()->published()->create();
        $collection = MediaCollection::factory()->for($concert)->create(['media_type' => 'photo']);
        $asset = MediaAsset::factory()->for($collection, 'collection')->create(['storage_disk' => 'local',
            'storage_key' => 'private/original.jpg', 'original_filename' => 'original.jpg', 'display_name' => 'Owned photo', 'size_bytes' => 10]);
        Storage::disk('local')->put($asset->storage_key, 'clean purchased original');
        $order = Order::factory()->paid()->create(['user_id' => $user->id]);
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'media_collection_id' => $collection->id,
            'media_asset_id' => $asset->id, 'item_type' => 'photo', 'snapshot_display_name' => 'Owned photo']);
        $entitlement = app(ActivateOrderMediaEntitlement::class)->execute($item, 'photo', collect([$asset]));

        return [$concert, $asset, $order, $item, $entitlement];
    }

    public function test_catalogue_loads_available_event_logos_and_handles_partial_event_models(): void
    {
        $user = $this->customer();
        $event = SchedulingEvent::create(['name' => 'Available competition', 'event_type' => 'competition', 'event_date' => '2026-09-04']);
        $this->token($user);
        $this->getJson('/api/v1/customer/media')->assertOk()
            ->assertJsonPath('data.available_competitions.0.uuid', $event->uuid)
            ->assertJsonPath('data.available_competitions.0.cover_url', null);
        $this->getJson('/api/v1/customer/competitions/'.$event->uuid)->assertForbidden();
        $event->update(['logo_path' => 'legacy/event-logo.jpg']);
        $logo = url(Storage::disk(config('uploads.public_disk'))->url('legacy/event-logo.jpg'));
        $this->getJson('/api/v1/customer/media')->assertOk()->assertJsonPath('data.available_competitions.0.cover_url', $logo);
        $partial = new SchedulingEvent;
        $this->assertNull($partial->crewLogoUrl());
        $partial->logo_path = 'legacy/event-logo.jpg';
        $this->assertSame($logo, $partial->crewLogoUrl());
    }

    public function test_gallery_and_order_contracts_use_public_identities_and_do_not_expose_storage(): void
    {
        $user = $this->customer();
        [$concert, $asset, $order] = $this->purchase($user);
        $this->token($user);
        $this->getJson('/api/v1/customer/gallery')->assertOk()->assertJsonPath('data.groups.0.albums.0.event_uuid', $concert->uuid);
        $this->getJson('/api/v1/customer/gallery?media=photos')->assertOk()->assertJsonPath('data.groups.0.albums.0.event_uuid', $concert->uuid);
        $this->getJson('/api/v1/customer/gallery?media=videos')->assertOk()->assertJsonPath('data.groups', []);
        $response = $this->getJson('/api/v1/customer/library/concert/'.$concert->uuid)->assertOk()
            ->assertJsonPath('data.items.0.uuid', $asset->uuid)->assertJsonPath('data.items.0.can_preview', true);
        $this->assertStringNotContainsString('private/original.jpg', $response->getContent());
        $this->assertStringNotContainsString('storage_disk', $response->getContent());
        $this->getJson('/api/v1/customer/orders')->assertOk()->assertJsonPath('data.orders.0.uuid', $order->uuid)
            ->assertJsonPath('data.orders.0.items.0.entitlements.0.state', 'ready');
        $this->getJson('/api/v1/customer/orders/'.$order->uuid)->assertOk()->assertJsonPath('data.number', $order->displayNumber());
        $preview = $this->get('/api/v1/customer/library/concert/'.$concert->uuid.'/assets/'.$asset->uuid.'/preview')->assertOk();
        $this->assertSame('clean purchased original', $preview->streamedContent());
        $this->assertDatabaseCount('order_media_asset_downloads', 0);
    }

    public function test_another_account_cannot_browse_preview_or_read_the_owners_order(): void
    {
        [$concert, $asset, $order] = $this->purchase($this->customer());
        $this->token($this->customer());
        $this->getJson('/api/v1/customer/gallery')->assertOk()->assertJsonPath('data.groups', []);
        $this->getJson('/api/v1/customer/library/concert/'.$concert->uuid)->assertNotFound();
        $this->getJson('/api/v1/customer/library/concert/'.$concert->uuid.'/assets/'.$asset->uuid.'/preview')->assertNotFound();
        $this->getJson('/api/v1/customer/orders/'.$order->uuid)->assertNotFound();
        $this->getJson('/api/v1/customer/orders')->assertOk()->assertJsonPath('data.orders', []);
    }

    public function test_expired_and_revoked_entitlements_cannot_supply_clean_previews(): void
    {
        $user = $this->customer();
        [$concert, $asset, , , $entitlement] = $this->purchase($user);
        $this->token($user);
        $path = '/api/v1/customer/library/concert/'.$concert->uuid.'/assets/'.$asset->uuid.'/preview';
        $entitlement->update(['expires_at' => now()->subDay()]);
        $this->getJson('/api/v1/customer/library/concert/'.$concert->uuid)->assertOk()->assertJsonPath('data.items.0.can_preview', false);
        $this->getJson($path)->assertStatus(410);
        $entitlement->update(['expires_at' => now()->addDay(), 'revoked_at' => now()]);
        $this->getJson($path)->assertNotFound();
    }

    public function test_customer_onboarding_token_scope_and_revocation_protect_new_routes(): void
    {
        $user = User::factory()->customer()->create();
        $this->token($user);
        $this->getJson('/api/v1/customer/gallery')->assertForbidden();
        $this->getJson('/api/v1/customer/orders')->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($user->createToken('crew', [TokenAbility::CrewMobile->value])->plainTextToken);
        $this->getJson('/api/v1/customer/gallery')->assertForbidden();
        $user = $this->customer();
        $this->token($user);
        $this->postJson('/api/v1/customer/auth/logout')->assertOk();
        Auth::forgetGuards();
        $this->getJson('/api/v1/customer/orders')->assertUnauthorized();
    }

    public function test_orders_paginate_and_pending_media_is_described_only_in_the_owners_order(): void
    {
        $user = $this->customer();
        $orders = Order::factory()->paid()->count(21)->create(['user_id' => $user->id]);
        $item = OrderItem::factory()->create(['order_id' => $orders->last()->id, 'item_type' => 'video']);
        $item->mediaEntitlements()->create(['user_id' => $user->id, 'media_type' => 'video']);
        $this->token($user);
        $this->getJson('/api/v1/customer/orders')->assertOk()->assertJsonPath('data.total', 21)->assertJsonPath('data.last_page', 2);
        $this->getJson('/api/v1/customer/orders?page=2')->assertOk()->assertJsonCount(1, 'data.orders');
        $this->getJson('/api/v1/customer/orders/'.$orders->last()->uuid)->assertOk()
            ->assertJsonPath('data.items.0.entitlements.0.state', 'preparing');
    }

    public function test_a_purchased_competition_album_preserves_the_web_event_access_gate(): void
    {
        $user = $this->customer();
        $event = SchedulingEvent::create(['name' => 'Competition', 'event_type' => 'competition', 'event_date' => '2026-09-04']);
        $collection = MediaCollection::factory()->forCompetition($event->id)->create(['media_type' => 'photo']);
        $asset = MediaAsset::factory()->for($collection, 'collection')->create();
        $order = Order::factory()->paid()->create(['user_id' => $user->id]);
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'media_collection_id' => $collection->id, 'media_asset_id' => $asset->id]);
        app(ActivateOrderMediaEntitlement::class)->execute($item, 'photo', collect([$asset]));
        $this->token($user);
        $this->getJson('/api/v1/customer/library/competition/'.$event->uuid)->assertForbidden();
        CustomerCompetitionRegistration::create(['user_id' => $user->id, 'scheduling_event_id' => $event->id, 'access_verified_at' => now()]);
        $this->getJson('/api/v1/customer/library/competition/'.$event->uuid)->assertOk();
    }

    public function test_read_marking_requires_event_access_and_does_not_accept_arbitrary_identifiers(): void
    {
        $user = $this->customer();
        $event = SchedulingEvent::create(['name' => 'Competition', 'event_type' => 'competition', 'event_date' => '2026-09-04']);
        $this->token($user);
        $this->postJson('/api/v1/customer/competitions/'.$event->uuid.'/recommended/seen', ['routines' => [Str::uuid()]])->assertForbidden();
        $this->postJson('/api/v1/customer/competitions/'.$event->uuid.'/recommended/seen', ['routines' => ['not-a-uuid']])->assertUnprocessable();
    }
}
