<?php

namespace Tests\Feature\Payments;

use App\Features\Concerts\Models\Concert;
use App\Features\Customers\Models\CustomerMediaArchive;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Models\MediaCollection;
use App\Features\Orders\Jobs\PrepareOrderPhotoZip;
use App\Features\Orders\Models\Order;
use App\Features\Orders\Models\OrderItem;
use App\Features\Orders\Models\OrderMediaEntitlement;
use App\Features\Orders\Services\CustomerOrderDownloads;
use App\Features\Orders\Services\CustomerOrderInvoice;
use App\Features\Orders\Services\CustomerOrderPresentation;
use App\Features\Payments\Models\CustomerMediaNotification;
use App\Features\StudioBilling\Models\StudioBillingSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class CustomerOrderReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_keeps_cart_details_and_paid_page_shows_account_link_and_deadlines(): void
    {
        $user = User::factory()->customer()->create();
        $concert = Concert::factory()->create(['name' => 'Junior Concert', 'event_date' => '2026-12-31']);
        $collection = MediaCollection::factory()->create(['concert_id' => $concert->id, 'name' => '01 Beyond the Hype']);
        $asset = MediaAsset::factory()->create(['media_collection_id' => $collection->id, 'media_type' => 'photo']);
        $order = Order::factory()->create(['user_id' => $user->id]);
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'media_collection_id' => $collection->id,
            'media_asset_id' => $asset->id, 'item_type' => 'photo', 'snapshot_display_name' => '01 Beyond the Hype',
            'snapshot_filename' => 'DPM-12345.jpg', 'metadata' => ['product' => 'concert_photo', 'concert_uuid' => $concert->uuid]]);
        app(CustomerOrderPresentation::class)->snapshot($order);
        $concert->update(['name' => 'Renamed after purchase']);
        $this->actingAs($user)->get(route('customer.checkout.show', $order))->assertOk()
            ->assertSee('Junior Concert')->assertSee('31 Dec 2026')->assertSee('DPM-12345.jpg')
            ->assertSee('Individual concert photo')->assertSee('data-gallery-preview', false)
            ->assertSee('Back to cart')->assertSee('Forgot to add your discount code?')
            ->assertDontSee('Your tax invoice will be available here after payment.')
            ->assertDontSee('Renamed after purchase')->assertDontSee('Download photo ZIP');
        $order->update(['status' => 'paid', 'paid_at' => now()]);
        $access = OrderMediaEntitlement::create(['order_item_id' => $item->id, 'media_type' => 'photo',
            'ready_at' => now(), 'expires_at' => now()->addYear()]);
        $access->assets()->attach($asset);
        $this->actingAs($user)->get(route('customer.checkout.show', $order))->assertOk()
            ->assertSee('Your purchased media has been added to My Media')->assertSee('Download before')
            ->assertSee($access->expires_at->format('j M Y'))->assertSee('Go to My Media')->assertSee('Download now')
            ->assertDontSee('Forgot to add your discount code?');
    }

    public function test_package_components_are_combined_and_prices_are_before_discount(): void
    {
        $order = Order::factory()->create();
        foreach (['photo' => 4000, 'video' => 1000] as $type => $amount) {
            OrderItem::factory()->create(['order_id' => $order->id, 'item_type' => $type,
                'unit_price_amount' => $amount, 'total_price_amount' => $amount / 2,
                'metadata' => ['product' => 'routine_package', 'selection_key' => 'routine_package:same-routine']]);
        }
        $rows = app(CustomerOrderPresentation::class)->rows($order);
        $this->assertCount(1, $rows);
        $this->assertSame(5000, $rows[0]['amount']);
        $this->assertSame('Routine package', $rows[0]['display']['product']);
    }

    public function test_invoice_requires_payment_and_owner_and_freezes_business_details(): void
    {
        $user = User::factory()->customer()->create();
        $order = Order::factory()->create(['user_id' => $user->id]);
        $settings = StudioBillingSetting::create(['business_name' => 'DancePro', 'abn' => '12 345 678 901', 'email' => 'accounts@example.test', 'bank_account' => 'never-expose-this']);
        OrderItem::factory()->create(['order_id' => $order->id]);
        $this->actingAs($user)->get(route('customer.checkout.invoice', $order))->assertNotFound();
        $order->update(['status' => 'paid', 'paid_at' => now()]);
        $invoice = app(CustomerOrderInvoice::class)->snapshot($order);
        $settings->update(['business_name' => 'Changed company']);
        $this->assertSame('DancePro', app(CustomerOrderInvoice::class)->snapshot($order)['issuer']['business_name']);
        $this->assertArrayNotHasKey('bank_account', $invoice['issuer']);
        $this->actingAs($user)->get(route('customer.checkout.invoice', $order))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs(User::factory()->customer()->create())->get(route('customer.checkout.invoice', $order))->assertNotFound();
    }

    public function test_zip_parts_are_bounded_and_exclude_videos_unknown_sizes_and_inactive_access(): void
    {
        [$order, $access, $assets] = $this->photoOrder(14);
        $assets[0]->update(['size_bytes' => 600_000_000]);
        $assets[1]->update(['size_bytes' => 600_000_000]);
        $assets[2]->update(['size_bytes' => 1_100_000_000]);
        $assets[3]->update(['size_bytes' => null]);
        $service = app(CustomerOrderDownloads::class);
        $parts = $service->parts($order);
        $this->assertCount(2, $parts);
        $this->assertSame($assets->filter(fn ($asset) => ! in_array($asset->id, [$assets[2]->id, $assets[3]->id], true))->pluck('id')->all(), collect($parts)->pluck('ids')->flatten()->all());
        foreach ($parts as $part) {
            $this->assertLessThan(1_000_000_000, $part['bytes']);
        }
        $access->update(['expires_at' => now()->subDay()]);
        $this->assertSame([], $service->parts($order));
        $access->update(['expires_at' => now()->addDay(), 'revoked_at' => now()]);
        $this->assertSame([], $service->parts($order));
    }

    public function test_zip_is_queued_reused_contains_exact_order_files_and_rechecks_access(): void
    {
        Storage::fake('local');
        Queue::fake();
        [$order, $access, $assets] = $this->photoOrder(11);
        foreach ($assets as $asset) {
            Storage::disk('local')->put($asset->storage_key, 'photo-'.$asset->id);
        }
        $service = app(CustomerOrderDownloads::class);
        $part = $service->parts($order)[0]['key'];
        $this->actingAs($order->user)->postJson(route('customer.checkout.prepare-zip', [$order, $part]))->assertStatus(202);
        $this->postJson(route('customer.checkout.prepare-zip', [$order, $part]))->assertStatus(202);
        Queue::assertPushed(PrepareOrderPhotoZip::class, 1);
        (new PrepareOrderPhotoZip($order->id, $part))->handle($service);
        $this->getJson(route('customer.checkout.zip-status', $order))->assertOk()->assertJsonFragment(['state' => 'ready']);
        $this->assertDatabaseHas('customer_media_notifications', ['user_id' => $order->user_id, 'order_id' => $order->id, 'type' => 'zip_ready']);
        $this->assertSame(1, CustomerMediaNotification::where('type', 'zip_ready')->count());
        $archive = CustomerMediaArchive::firstOrFail();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('local')->path($archive->storage_key)));
        $this->assertSame(11, $zip->numFiles);
        $this->assertSame('photo-'.$assets[0]->id, $zip->getFromIndex(0));
        $this->assertNotEquals($zip->getNameIndex(0), $zip->getNameIndex(1));
        $zip->close();
        $this->get(route('customer.checkout.photos-zip', [$order, $part]))->assertOk();
        $this->assertDatabaseCount('order_media_asset_downloads', 11);
        $this->postJson(route('customer.checkout.prepare-zip', [$order, $part]))->assertStatus(202);
        Queue::assertPushed(PrepareOrderPhotoZip::class, 1);
        $this->actingAs(User::factory()->customer()->create())->get(route('customer.checkout.photos-zip', [$order, $part]))->assertNotFound();
        $this->postJson(route('customer.checkout.prepare-zip', [$order, $part]))->assertNotFound();
        $access->update(['revoked_at' => now()]);
        $this->actingAs($order->user)->get(route('customer.checkout.photos-zip', [$order, $part]))->assertNotFound();
    }

    public function test_individual_downloads_are_paginated_and_failed_zip_can_be_retried(): void
    {
        Queue::fake();
        [$order] = $this->photoOrder(51);
        $service = app(CustomerOrderDownloads::class);
        $part = $service->parts($order)[0]['key'];
        (new PrepareOrderPhotoZip($order->id, $part))->failed(new \RuntimeException('Private internal error'));
        $this->actingAs($order->user)->get(route('customer.checkout.show', $order))->assertOk()
            ->assertViewHas('downloads', fn ($downloads) => $downloads->count() === 50 && $downloads->total() === 51)
            ->assertSee('Try preparing ZIP again')->assertDontSee('Private internal error');
        $this->get(route('customer.checkout.show', [$order, 'downloads_page' => 2]))->assertOk()
            ->assertViewHas('downloads', fn ($downloads) => $downloads->count() === 1);
        $this->postJson(route('customer.checkout.prepare-zip', [$order, $part]))->assertStatus(202);
        Queue::assertPushed(PrepareOrderPhotoZip::class, 1);
    }

    public function test_small_photo_orders_have_individual_downloads_without_zip_preparation(): void
    {
        [$order] = $this->photoOrder(10);
        $this->assertSame([], app(CustomerOrderDownloads::class)->parts($order));
        $this->actingAs($order->user)->get(route('customer.checkout.show', $order))->assertOk()
            ->assertSee('Individual files (10)')->assertDontSee('data-zip-part=', false);
    }

    public function test_expired_zip_cache_can_be_prepared_again(): void
    {
        Queue::fake();
        [$order] = $this->photoOrder(11);
        $service = app(CustomerOrderDownloads::class);
        $part = $service->parts($order)[0]['key'];
        Cache::put($service->cacheKey($order, $part), ['state' => 'ready', 'archive_id' => 999999], now()->addDay());
        $this->actingAs($order->user)->postJson(route('customer.checkout.prepare-zip', [$order, $part]))->assertStatus(202);
        Queue::assertPushed(PrepareOrderPhotoZip::class, 1);
    }

    public function test_invoice_combines_matching_products_without_photo_or_event_details(): void
    {
        $order = Order::factory()->paid()->create(['subtotal_amount' => 18200, 'total_amount' => 18200]);
        foreach ([[1, 100], [2, 100], [2, 200]] as [$quantity, $price]) {
            OrderItem::factory()->create(['order_id' => $order->id, 'quantity' => $quantity,
                'unit_price_amount' => $price, 'total_price_amount' => $price * $quantity,
                'snapshot_filename' => 'private-filename.jpg', 'snapshot_display_name' => 'Do not list this routine',
                'metadata' => ['product' => 'concert_photo']]);
        }
        foreach (['first' => [4000, 1000], 'second' => [4000, 1000], 'third' => [6500, 1000]] as $key => $prices) {
            foreach ($prices as $component => $price) {
                OrderItem::factory()->create(['order_id' => $order->id, 'item_type' => $component === 0 ? 'photo' : 'video',
                    'unit_price_amount' => $price, 'total_price_amount' => $price,
                    'metadata' => ['product' => 'routine_package', 'selection_key' => 'package:'.$key]]);
            }
        }
        $rows = app(CustomerOrderInvoice::class)->lines($order);
        $this->assertSame([
            ['item' => 'Individual concert photo', 'quantity' => 3, 'amount' => 300],
            ['item' => 'Individual concert photo', 'quantity' => 2, 'amount' => 400],
            ['item' => 'Competition package', 'quantity' => 2, 'amount' => 10000],
            ['item' => 'Competition package', 'quantity' => 1, 'amount' => 7500],
        ], $rows->all());
        $this->assertSame($order->subtotal_amount, $rows->sum('amount'));
        $html = view('customers.checkout.invoice', ['order' => $order, 'rows' => $rows, 'logo' => '',
            'invoice' => ['test' => true, 'issued_at' => now()->toIso8601String(),
                'issuer' => ['business_name' => 'DancePro', 'abn' => 'Test ABN', 'email' => 'test@example.test']]])->render();
        $this->assertStringContainsString('Competition package', $html);
        $this->assertStringContainsString('Quantity', $html);
        $this->assertStringNotContainsString('private-filename.jpg', $html);
        $this->assertStringNotContainsString('Do not list this routine', $html);
    }

    private function photoOrder(int $count): array
    {
        $order = Order::factory()->paid()->create(['user_id' => User::factory()->customer()]);
        $collection = MediaCollection::factory()->create(['media_type' => 'photo']);
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'item_type' => 'photo', 'media_asset_id' => null, 'media_collection_id' => $collection->id]);
        $assets = MediaAsset::factory()->count($count)->create(['media_collection_id' => $collection->id,
            'storage_disk' => 'local', 'media_type' => 'photo', 'status' => 'available', 'original_filename' => 'duplicate.jpg', 'size_bytes' => 10]);
        $access = OrderMediaEntitlement::create(['order_item_id' => $item->id, 'media_type' => 'photo', 'ready_at' => now(), 'expires_at' => now()->addYear()]);
        $access->assets()->attach($assets->pluck('id'));

        return [$order, $access, $assets];
    }

    public function test_legacy_director_breakdown_uses_purchase_evidence_not_a_one_dollar_price_alone(): void
    {
        $order = Order::factory()->create(['subtotal_amount' => 300, 'total_amount' => 300,
            'metadata' => ['cart_groups' => [['kind' => 'concert', 'source_uuid' => 'historic-studio',
                'subtotal' => 100, 'bulk_eligible_subtotal' => 0]]]]);
        foreach ([['principal_price' => true], ['cart_group_key' => 'concert:historic-studio'], []] as $metadata) {
            OrderItem::factory()->create(['order_id' => $order->id, 'quantity' => 1,
                'unit_price_amount' => 100, 'total_price_amount' => 100,
                'metadata' => ['product' => 'concert_photo'] + $metadata]);
        }
        $presentation = app(CustomerOrderPresentation::class);
        $this->assertSame(['subtotal' => 2100, 'director_discount' => 1800], $presentation->totals($order));
        $this->assertSame([1000, 1000, 100], $presentation->rows($order)->pluck('amount')->all());
        $this->assertSame(300, $order->fresh()->subtotal_amount);
        $this->assertSame(300, $order->fresh()->total_amount);
    }
}
