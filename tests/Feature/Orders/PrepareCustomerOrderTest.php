<?php

namespace Tests\Feature\Orders;

use App\Features\Concerts\Models\Concert;
use App\Features\Customers\Models\CustomerConcertPhotoSelection;
use App\Features\Customers\Models\CustomerMediaSelection;
use App\Features\Customers\Models\CustomerStudio;
use App\Features\Customers\Services\CompetitionOrderCatalogue;
use App\Features\Customers\Services\CustomerAccountMediaSelections;
use App\Features\Customers\Services\CustomerCompetitionAccess;
use App\Features\Customers\Services\CustomerCompetitionCart;
use App\Features\Customers\Services\CustomerConcertPhotoCart;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Models\MediaCollection;
use App\Features\Media\Models\MediaDiscountCode;
use App\Features\Media\Models\MediaPriceList;
use App\Features\Media\Support\MediaType;
use App\Features\Orders\Services\ActivateOrderMediaEntitlement;
use App\Features\Orders\Services\CustomerOrderInvoice;
use App\Features\Orders\Services\CustomerOrderPresentation;
use App\Features\Orders\Services\PrepareCustomerOrder;
use App\Features\Orders\Services\ReleasePendingCompetitionVideos;
use App\Features\Orders\Support\OrderStatus;
use App\Features\Payments\Services\CustomerCredits;
use App\Features\Payments\Services\ValidatePayableOrder;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Studios\Models\Studio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class PrepareCustomerOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_individual_video_preorder_waits_and_attaches_the_released_routine_video(): void
    {
        Notification::fake();
        $user = User::factory()->customer()->create();
        $event = SchedulingEvent::create(['name' => 'Pre-order event', 'event_type' => 'competition', 'event_date' => now()]);
        $item = (string) Str::uuid();
        $selection = CustomerMediaSelection::create(['user_id' => $user->id, 'scheduling_event_id' => $event->id,
            'selection_key' => 'routine_video:'.$item, 'product' => 'routine_video', 'item_uuid' => $item, 'in_cart' => true]);
        $photos = MediaCollection::factory()->forCompetition($event->id)->create(['media_type' => MediaType::Photo]);
        $this->mock(CustomerCompetitionAccess::class)->shouldReceive('allows')->andReturn(true);
        $this->mock(CustomerCompetitionCart::class)->shouldReceive('forEvent')->andReturn([
            'cart' => collect([$selection]), 'priced' => collect([$selection]), 'lineAmounts' => [$selection->id => 1800],
            'subtotal' => 1800, 'total' => 1800,
        ]);
        $this->mock(CompetitionOrderCatalogue::class)->shouldReceive('readyRoutine')->once()->andReturn([
            'collection' => $photos, 'assets' => collect([MediaAsset::factory()->create(['media_collection_id' => $photos->id])]),
        ]);
        $order = app(PrepareCustomerOrder::class)->competition($user, $event);
        $line = $order->items->sole();
        $this->assertSame(1800, $order->total_amount);
        $this->assertTrue($line->metadata['media_pending']);
        $this->assertNull($line->snapshot_storage_key);
        $this->actingAs($user)->get(route('customer.checkout.show', $order))->assertOk()
            ->assertDontSee('Your routine video is being prepared')->assertDontSee('Some media will be supplied when ready.')
            ->assertDontSee('Pending routine video');
        $order->update(['status' => OrderStatus::Paid, 'paid_at' => now()]);
        $entitlement = app(ActivateOrderMediaEntitlement::class)->execute($line, 'video', collect());
        $this->assertNull($entitlement->ready_at);
        $this->get(route('customer.checkout.show', $order))->assertOk()->assertSee('Your routine video is being prepared')
            ->assertSee('will appear automatically in')->assertSee('My Gallery');
        $video = MediaCollection::factory()->forCompetition($event->id)->create([
            'media_type' => MediaType::Video, 'status' => 'published', 'visibility' => 'customer',
            'published_at' => now(), 'metadata' => ['item_uuid' => $item],
        ]);
        $asset = MediaAsset::factory()->create(['media_collection_id' => $video->id, 'media_type' => MediaType::Video,
            'status' => 'available', 'is_visible' => true, 'verified_at' => now()]);
        app(ReleasePendingCompetitionVideos::class)->forCollection($event, $video);
        $this->assertFalse($line->fresh()->metadata['media_pending']);
        $this->assertNotNull($entitlement->fresh()->ready_at);
        $this->assertSame([$asset->id], $entitlement->fresh()->assets->pluck('id')->all());
    }

    public function test_pending_package_has_a_frozen_photo_item_and_a_separate_waiting_video_source(): void
    {
        $user = User::factory()->customer()->create();
        $event = SchedulingEvent::create(['name' => 'Order event', 'event_type' => 'competition', 'event_date' => now()->toDateString()]);
        $itemUuid = (string) Str::uuid();
        $selection = CustomerMediaSelection::create(['user_id' => $user->id, 'scheduling_event_id' => $event->id,
            'selection_key' => 'routine_package:'.$itemUuid, 'product' => 'routine_package',
            'item_uuid' => $itemUuid, 'in_cart' => true]);
        $photoUuid = (string) Str::uuid();
        $included = CustomerMediaSelection::create(['user_id' => $user->id, 'scheduling_event_id' => $event->id,
            'selection_key' => 'photo:'.$photoUuid, 'product' => 'photo', 'item_uuid' => $itemUuid,
            'photo_uuid' => $photoUuid, 'in_cart' => true, 'is_favourite' => true]);
        $collection = MediaCollection::factory()->forCompetition($event->id)->create(['media_type' => MediaType::Photo]);
        $photo = MediaAsset::factory()->create(['media_collection_id' => $collection->id, 'media_type' => MediaType::Photo]);

        $this->mock(CustomerCompetitionAccess::class)->shouldReceive('allows')->andReturn(true);
        $this->mock(CustomerCompetitionCart::class)->shouldReceive('forEvent')->andReturn([
            'cart' => collect([$selection, $included]), 'priced' => collect([$selection]), 'lineAmounts' => [$selection->id => 4500],
            'subtotal' => 4500, 'total' => 4500,
        ]);
        $this->mock(CompetitionOrderCatalogue::class)->shouldReceive('readyRoutine')->andReturn([
            'collection' => $collection, 'assets' => collect([$photo]),
        ]);

        $prepare = app(PrepareCustomerOrder::class);
        $order = $prepare->competition($user, $event);
        $again = $prepare->competition($user, $event);

        $this->assertSame($order->id, $again->id);
        $this->assertSame(4500, $order->subtotal_amount);
        $this->assertSame(4500, $order->total_amount);
        $this->assertSame(['photo', 'video'], $order->items->pluck('item_type')->all());
        $this->assertSame([2700, 1800], $order->items->pluck('total_price_amount')->all());
        $this->assertSame([$photo->uuid], $order->items[0]->metadata['asset_uuids']);
        $this->assertSame([], $order->items[1]->metadata['asset_uuids']);
        $this->assertSame([$included->selection_key, $selection->selection_key], $order->metadata['cart_selection_keys']);
        $this->assertSame([$selection->id, $included->id], $order->metadata['cart_selection_ids']);
        $this->assertNull($order->items[1]->snapshot_storage_key);
        $this->assertDatabaseCount('orders', 1);

        $order->update(['status' => OrderStatus::Paid, 'paid_at' => now()]);
        $this->assertModelMissing($selection);
        $this->assertModelMissing($included);
    }

    public function test_a_changed_cart_creates_a_new_draft_without_altering_the_old_snapshot(): void
    {
        $user = User::factory()->customer()->create();
        $event = SchedulingEvent::create(['name' => 'Order event', 'event_type' => 'competition', 'event_date' => now()->toDateString()]);
        $itemUuid = (string) Str::uuid();
        $selection = CustomerMediaSelection::create(['user_id' => $user->id, 'scheduling_event_id' => $event->id,
            'selection_key' => 'routine_photos:'.$itemUuid, 'product' => 'routine_photos',
            'item_uuid' => $itemUuid, 'in_cart' => true]);
        $collection = MediaCollection::factory()->forCompetition($event->id)->create(['media_type' => MediaType::Photo]);
        $first = MediaAsset::factory()->create(['media_collection_id' => $collection->id, 'media_type' => MediaType::Photo]);
        $second = MediaAsset::factory()->create(['media_collection_id' => $collection->id, 'media_type' => MediaType::Photo]);

        $this->mock(CustomerCompetitionAccess::class)->shouldReceive('allows')->andReturn(true);
        $this->mock(CustomerCompetitionCart::class)->shouldReceive('forEvent')->andReturn([
            'priced' => collect([$selection]), 'lineAmounts' => [$selection->id => 4000],
            'subtotal' => 4000, 'total' => 4000,
        ]);
        $this->mock(CompetitionOrderCatalogue::class)->shouldReceive('readyRoutine')
            ->andReturn(['collection' => $collection, 'assets' => collect([$first])],
                ['collection' => $collection, 'assets' => collect([$first, $second])]);

        $prepare = app(PrepareCustomerOrder::class);
        $original = $prepare->competition($user, $event);
        $changed = $prepare->competition($user, $event);

        $this->assertNotSame($original->id, $changed->id);
        $this->assertSame('cancelled', $original->fresh()->status->value);
        $this->assertSame([$first->uuid], $original->items[0]->metadata['asset_uuids']);
        $this->assertSame([$first->uuid, $second->uuid], $changed->items[0]->metadata['asset_uuids']);
    }

    public function test_code_reduces_bulk_qualifying_spend_before_the_order_is_allocated(): void
    {
        $user = User::factory()->customer()->create();
        $studio = Studio::factory()->create();
        $concert = Concert::factory()->create(['studio_id' => $studio->id]);
        $collection = MediaCollection::factory()->create(['concert_id' => $concert->id]);
        $selections = collect(range(1, 10))->map(function () use ($collection, $concert): CustomerConcertPhotoSelection {
            $asset = MediaAsset::factory()->create(['media_collection_id' => $collection->id]);
            $selection = new CustomerConcertPhotoSelection;
            $selection->setRelation('asset', $asset);
            $selection->setRelation('concert', $concert);

            return $selection;
        });
        $this->mock(CustomerConcertPhotoCart::class)->shouldReceive('forStudio')->andReturn([
            'cart' => $selections, 'subtotal' => 10000, 'bulk_eligible_subtotal' => 10000,
            'lineAmounts' => [null => 1000], 'principalPrice' => false, 'total' => 9500,
        ]);

        MediaDiscountCode::create(['code' => 'CONCERT10', 'percent' => 10, 'enabled' => true]);
        $order = app(PrepareCustomerOrder::class)->concertPhotos($user, $studio, 'concert10');

        $this->assertSame(10, $order->items->count());
        $this->assertSame(10000, $order->subtotal_amount);
        $this->assertSame(9000, $order->total_amount);
        $this->assertSame(9000, $order->items->sum('total_price_amount'));
        $this->assertSame(1000, $order->metadata['discount_amount']);
        $this->assertSame(0, $order->metadata['bulk_discount_amount']);
        $this->assertSame('CONCERT10', $order->metadata['discount_code']);
        $this->assertSame(1000, $order->metadata['discount_code_amount']);
        $this->assertCount(10, $order->metadata['cart_asset_uuids']);
        $this->assertTrue($order->items->every(fn ($item) => count($item->metadata['asset_uuids']) === 1));
    }

    public function test_a_fixed_code_can_move_a_cart_below_the_bulk_threshold(): void
    {
        $user = User::factory()->customer()->create();
        $staff = User::factory()->staff()->create();
        $event = SchedulingEvent::create(['name' => 'Fixed code event', 'event_type' => 'competition', 'event_date' => now()]);
        $itemUuid = (string) Str::uuid();
        $selection = CustomerMediaSelection::create(['user_id' => $user->id, 'scheduling_event_id' => $event->id,
            'selection_key' => 'routine_photos:'.$itemUuid, 'product' => 'routine_photos', 'item_uuid' => $itemUuid, 'in_cart' => true]);
        $collection = MediaCollection::factory()->forCompetition($event->id)->create(['media_type' => MediaType::Photo]);
        $photo = MediaAsset::factory()->create(['media_collection_id' => $collection->id, 'media_type' => MediaType::Photo]);
        $this->mock(CustomerCompetitionAccess::class)->shouldReceive('allows')->andReturn(true);
        $this->mock(CustomerCompetitionCart::class)->shouldReceive('forEvent')->andReturn([
            'cart' => collect([$selection]), 'priced' => collect([$selection]), 'lineAmounts' => [$selection->id => 12000],
            'subtotal' => 12000, 'bulk_eligible_subtotal' => 12000, 'total' => 11400,
        ]);
        $this->mock(CompetitionOrderCatalogue::class)->shouldReceive('readyRoutine')->andReturn([
            'collection' => $collection, 'assets' => collect([$photo]),
        ]);
        MediaDiscountCode::create(['code' => 'ONCE40', 'discount_type' => 'fixed', 'percent' => null,
            'amount' => 4000, 'enabled' => true, 'ends_at' => now()->endOfMonth(), 'max_redemptions' => 1]);
        app(CustomerCredits::class)->grant($user, 3000, $staff, 'Customer service credit');

        $order = app(PrepareCustomerOrder::class)->competition($user, $event, 'once40', true);

        $this->assertSame(12000, $order->subtotal_amount);
        $this->assertSame(5000, $order->total_amount);
        $this->assertSame(5000, $order->paymentAmount());
        $this->assertSame(455, $order->tax_amount);
        $this->assertSame(455, $order->items->sum('tax_amount'));
        $this->assertSame(8000, $order->items->sum('total_price_amount'));
        $this->assertSame(5000, $order->items->sum(fn ($item): int => $item->metadata['net_after_account_credit']));
        $this->assertSame(1000, $order->items->first()->tax_rate_basis_points);
        $this->assertSame(4000, $order->metadata['discount_code_amount']);
        $this->assertSame(0, $order->metadata['bulk_discount_amount']);
        $this->assertSame(8000, $order->metadata['total_before_account_credit']);
        $this->assertSame(3000, $order->metadata['account_credit_amount']);

        MediaPriceList::query()->where('gallery_type', 'competition')->where('is_default', true)
            ->firstOrFail()->update(['taxable_products' => []]);
        $gstFreeOrder = app(PrepareCustomerOrder::class)->competition($user, $event, 'once40');

        $this->assertNotSame($order->id, $gstFreeOrder->id);
        $this->assertSame(0, $gstFreeOrder->tax_amount);
        $this->assertSame(0, $gstFreeOrder->items->first()->tax_rate_basis_points);
    }

    public function test_account_cart_combines_selected_events_with_one_code_credit_and_payment_total(): void
    {
        $user = User::factory()->customer()->create();
        $staff = User::factory()->staff()->create();
        $firstEvent = SchedulingEvent::create(['name' => 'First event', 'event_type' => 'competition', 'event_date' => now()]);
        $secondEvent = SchedulingEvent::create(['name' => 'Second event', 'event_type' => 'competition', 'event_date' => now()]);
        $firstItem = (string) Str::uuid();
        $secondItem = (string) Str::uuid();
        $firstSelection = CustomerMediaSelection::create([
            'user_id' => $user->id, 'scheduling_event_id' => $firstEvent->id,
            'selection_key' => 'routine_photos:'.$firstItem, 'product' => 'routine_photos',
            'item_uuid' => $firstItem, 'in_cart' => true,
        ]);
        $secondSelection = CustomerMediaSelection::create([
            'user_id' => $user->id, 'scheduling_event_id' => $secondEvent->id,
            'selection_key' => 'routine_photos:'.$secondItem, 'product' => 'routine_photos',
            'item_uuid' => $secondItem, 'in_cart' => true,
        ]);
        $firstCollection = MediaCollection::factory()->forCompetition($firstEvent->id)->create(['media_type' => MediaType::Photo]);
        $secondCollection = MediaCollection::factory()->forCompetition($secondEvent->id)->create(['media_type' => MediaType::Photo]);
        $firstPhoto = MediaAsset::factory()->create(['media_collection_id' => $firstCollection->id, 'media_type' => MediaType::Photo]);
        $secondPhoto = MediaAsset::factory()->create(['media_collection_id' => $secondCollection->id, 'media_type' => MediaType::Photo]);

        $groups = collect([
            ['kind' => 'competition', 'event' => $firstEvent, 'selections' => collect([$firstSelection]),
                'lineAmounts' => [$firstSelection->id => 4000], 'subtotal' => 4000, 'bulk_eligible_subtotal' => 4000],
            ['kind' => 'competition', 'event' => $secondEvent, 'selections' => collect([$secondSelection]),
                'lineAmounts' => [$secondSelection->id => 4500], 'subtotal' => 4500, 'bulk_eligible_subtotal' => 4500],
        ]);
        $this->mock(CustomerAccountMediaSelections::class)->shouldReceive('forUser')->once()
            ->withArgs(fn (User $account, string $mode): bool => $account->is($user) && $mode === 'cart')
            ->andReturn(['groups' => $groups]);
        $this->mock(CustomerCompetitionAccess::class)->shouldReceive('allows')->twice()->andReturn(true);
        $this->mock(CompetitionOrderCatalogue::class)->shouldReceive('readyRoutine')->twice()->andReturn(
            ['collection' => $firstCollection, 'assets' => collect([$firstPhoto])],
            ['collection' => $secondCollection, 'assets' => collect([$secondPhoto])],
        );
        MediaDiscountCode::create(['code' => 'GROUP10', 'discount_type' => 'fixed', 'percent' => null,
            'amount' => 1000, 'enabled' => true]);
        app(CustomerCredits::class)->grant($user, 1500, $staff, 'Grouped checkout credit');

        $order = app(PrepareCustomerOrder::class)->accountCart($user, [
            'competition:'.$firstEvent->uuid,
            'competition:'.$secondEvent->uuid,
        ], 'group10', true);

        $this->assertSame('account_cart', $order->metadata['kind']);
        $this->assertSame(8500, $order->subtotal_amount);
        $this->assertSame(6000, $order->total_amount);
        $this->assertSame(6000, $order->paymentAmount());
        $this->assertSame(1000, $order->metadata['discount_code_amount']);
        $this->assertSame(1500, $order->metadata['account_credit_amount']);
        $this->assertCount(2, $order->metadata['cart_groups']);
        foreach ($order->metadata['cart_groups'] as $group) {
            $this->assertSame($group['total'], $order->items->filter(fn ($item) => $item->metadata['event_uuid'] === $group['source_uuid'])->sum('total_price_amount'));
        }
        $this->assertSame(7500, $order->items->sum('total_price_amount'));
        $this->assertSame(6000, $order->items->sum(fn ($item): int => $item->metadata['net_after_account_credit']));

        $order->update(['status' => OrderStatus::Paid, 'paid_at' => now()]);
        $this->assertModelMissing($firstSelection);
        $this->assertModelMissing($secondSelection);
    }

    public function test_studio_cart_combines_concerts_without_discounting_competitions_or_other_studios(): void
    {
        $user = User::factory()->customer()->create();
        $first = Concert::factory()->published()->create(['name' => 'Junior concert']);
        $second = Concert::factory()->published()->create(['name' => 'Senior concert', 'studio_id' => $first->studio_id]);
        $other = Concert::factory()->published()->create(['name' => 'Other studio concert']);
        foreach ([$first, $other] as $concert) {
            CustomerStudio::create([
                'user_id' => $user->id, 'studio_id' => $concert->studio_id, 'access_verified_at' => now(),
            ]);
        }
        foreach ([$first, $second, $other] as $concert) {
            $collection = MediaCollection::factory()->create([
                'concert_id' => $concert->id, 'competition_id' => null, 'media_type' => MediaType::Photo,
                'status' => 'published', 'visibility' => 'customer', 'published_at' => now(),
            ]);
            foreach (range(1, 6) as $index) {
                $asset = MediaAsset::factory()->create(['media_collection_id' => $collection->id,
                    'media_type' => MediaType::Photo, 'status' => 'available', 'is_visible' => true]);
                CustomerConcertPhotoSelection::create(['user_id' => $user->id, 'studio_id' => $concert->studio_id,
                    'concert_id' => $concert->id, 'media_asset_id' => $asset->id, 'in_cart' => true]);
            }
        }
        $competition = SchedulingEvent::create(['name' => 'Competition', 'event_type' => 'competition', 'event_date' => now()->addDay()]);
        $item = (string) Str::uuid();
        $selection = CustomerMediaSelection::create(['user_id' => $user->id, 'scheduling_event_id' => $competition->id,
            'selection_key' => 'routine_photos:'.$item, 'product' => 'routine_photos', 'item_uuid' => $item, 'in_cart' => true]);
        $collection = MediaCollection::factory()->forCompetition($competition->id)->create(['media_type' => MediaType::Photo]);
        $photo = MediaAsset::factory()->create(['media_collection_id' => $collection->id, 'media_type' => MediaType::Photo]);
        $this->mock(CustomerCompetitionCart::class)->shouldReceive('forEvent')->andReturn([
            'selections' => collect([$selection]), 'selectionDetails' => [], 'lineAmounts' => [$selection->id => 4500],
            'subtotal' => 4500, 'discount' => 0, 'total' => 4500, 'discount_percent' => 0,
        ]);
        $this->mock(CustomerCompetitionAccess::class)->shouldReceive('allows')->andReturn(true);
        $this->mock(CompetitionOrderCatalogue::class)->shouldReceive('readyRoutine')
            ->andReturn(['collection' => $collection, 'assets' => collect([$photo])]);
        $data = app(CustomerAccountMediaSelections::class)->forUser($user, 'cart');
        $studio = $data['groups']->firstWhere('studio.id', $first->studio_id);
        $this->assertCount(3, $data['groups']);
        $this->assertCount(2, $studio['events']);
        $this->assertSame(12000, $studio['subtotal']);
        $this->assertSame(600, $studio['discount']);
        $this->assertSame(11400, $studio['total']);
        $this->assertSame(0, $data['groups']->firstWhere('studio.id', $other->studio_id)['discount']);
        $keys = ['concert:'.$first->studio->uuid, 'competition:'.$competition->uuid];
        $order = app(PrepareCustomerOrder::class)->accountCart($user, $keys);
        $this->assertSame(16500, $order->subtotal_amount);
        $this->assertSame(15900, $order->total_amount);
        $this->assertSame(600, $order->metadata['bulk_discount_amount']);
        $this->assertSame(11400, $order->items->where('metadata.event_kind', 'concert')->sum('total_price_amount'));
        $this->assertSame(4500, $order->items->where('metadata.event_kind', 'competition')->sum('total_price_amount'));
        $this->assertSame(5700, $order->items->where('metadata.concert_uuid', $first->uuid)->sum('total_price_amount'));
        app(ValidatePayableOrder::class)->execute($order);

        MediaDiscountCode::create(['code' => 'STUDIO20', 'discount_type' => 'fixed', 'amount' => 2000, 'enabled' => true]);
        $discounted = app(PrepareCustomerOrder::class)->accountCart($user, $keys, 'STUDIO20');
        foreach ($discounted->metadata['cart_groups'] as $group) {
            $items = $discounted->items->where('metadata.event_kind', $group['kind']);
            $this->assertSame($group['total'], $items->sum('total_price_amount'));
            $eligible = max(0, $group['bulk_eligible_subtotal'] - $group['discount_code_amount']);
            $this->assertSame($group['kind'] === 'concert' ? intdiv($eligible * 5, 100) : 0, $group['bulk_discount_amount']);
        }
        $this->assertSame($discounted->total_amount, $discounted->items->sum('total_price_amount'));
        $this->assertSame($discounted->tax_amount, $discounted->items->sum('tax_amount'));
        app(ValidatePayableOrder::class)->execute($discounted);
        $discounted->update(['status' => OrderStatus::Paid, 'paid_at' => now()]);
        $this->assertSame(0, CustomerConcertPhotoSelection::where('studio_id', $first->studio_id)->count());
        $this->assertSame(6, CustomerConcertPhotoSelection::where('studio_id', $other->studio_id)->count());
        $this->assertModelMissing($selection);
    }

    public function test_director_list_price_and_discount_are_frozen_without_changing_charge_or_code_basis(): void
    {
        $user = User::factory()->customer()->create();
        $concert = Concert::factory()->published()->create();
        $concert->studio->update(['contact_email' => $user->email]);
        CustomerStudio::create(['user_id' => $user->id, 'studio_id' => $concert->studio_id, 'access_verified_at' => now()]);
        $collection = MediaCollection::factory()->create(['concert_id' => $concert->id, 'competition_id' => null,
            'media_type' => 'photo', 'status' => 'published', 'visibility' => 'customer', 'published_at' => now()]);
        foreach (range(1, 2) as $index) {
            $asset = MediaAsset::factory()->create(['media_collection_id' => $collection->id,
                'media_type' => 'photo', 'status' => 'available', 'is_visible' => true]);
            CustomerConcertPhotoSelection::create(['user_id' => $user->id, 'studio_id' => $concert->studio_id,
                'concert_id' => $concert->id, 'media_asset_id' => $asset->id, 'in_cart' => true]);
        }
        $present = app(CustomerOrderPresentation::class);
        $invoice = app(CustomerOrderInvoice::class);
        $prepare = app(PrepareCustomerOrder::class);
        foreach ([$prepare->concertPhotos($user, $concert->studio),
            $prepare->accountCart($user, ['concert:'.$concert->studio->uuid])] as $order) {
            $this->assertSame(200, $order->total_amount);
            $this->assertSame(18, $order->tax_amount);
            $this->assertSame(0, $order->metadata['bulk_discount_amount']);
            $this->assertSame(['subtotal' => 2000, 'director_discount' => 1800], $present->totals($order));
            $this->assertSame([1000, 1000], $present->rows($order)->pluck('amount')->all());
            $this->assertSame([['item' => 'Individual concert photo', 'quantity' => 2, 'amount' => 2000]], $invoice->lines($order)->all());
            $this->actingAs($user)->get(route('customer.checkout.show', $order))->assertOk()
                ->assertSee('$20.00')->assertSee('Studio director discount')->assertSee('−$18.00')->assertSee('$2.00');
        }
        MediaDiscountCode::create(['code' => 'DIRECTOR10', 'discount_type' => 'percent', 'percent' => 10, 'enabled' => true]);
        $discounted = $prepare->accountCart($user, ['concert:'.$concert->studio->uuid], 'DIRECTOR10');
        $this->assertSame(20, $discounted->metadata['discount_code_amount']);
        $this->assertSame(180, $discounted->total_amount);
        $this->assertSame(16, $discounted->tax_amount);
        $concert->studio->update(['contact_email' => 'changed@example.test']);
        $this->assertSame(['subtotal' => 2000, 'director_discount' => 1800], $present->totals($discounted->fresh()));
        $discounted->update(['status' => OrderStatus::Paid, 'paid_at' => now()]);
        $this->actingAs($user)->get(route('customer.media.orders.index'))->assertOk()
            ->assertSee('Studio director discount')->assertSee('−$18.00');
        $html = view('customers.checkout.invoice', ['order' => $discounted, 'rows' => $invoice->lines($discounted),
            'logo' => '', 'invoice' => ['test' => true, 'issued_at' => now()->toIso8601String(),
                'issuer' => ['business_name' => 'DancePro', 'abn' => '12345678901', 'email' => 'test@example.test']]])->render();
        $this->assertStringContainsString('$20.00', $html);
        $this->assertStringContainsString('Studio director discount', $html);
        $this->assertStringContainsString('−$18.00', $html);
        $this->assertStringContainsString('$1.80', $html);
    }
}
