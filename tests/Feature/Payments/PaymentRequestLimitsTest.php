<?php

namespace Tests\Feature\Payments;

use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Models\MediaCollection;
use App\Features\Orders\Models\Order;
use App\Features\Orders\Models\OrderItem;
use App\Features\Orders\Services\ActivateOrderMediaEntitlement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentRequestLimitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_hundred_photo_previews_do_not_block_payment_for_a_hundred_photo_order(): void
    {
        config(['payments.driver' => 'fake']);
        Storage::fake('local');
        $this->freezeTime();
        $user = User::factory()->customer()->create();
        $collection = MediaCollection::factory()->create(['media_type' => 'photo']);
        $assets = MediaAsset::factory()->count(100)->create(['media_collection_id' => $collection->id,
            'media_type' => 'photo', 'storage_disk' => 'local']);
        foreach ($assets as $asset) {
            Storage::disk('local')->put($asset->storage_key, 'clean original');
        }
        $paid = Order::factory()->paid()->create(['user_id' => $user->id]);
        $item = OrderItem::factory()->create(['order_id' => $paid->id,
            'media_collection_id' => $collection->id, 'media_asset_id' => null, 'item_type' => 'photo']);
        $access = app(ActivateOrderMediaEntitlement::class)->execute($item, 'photo', $assets);
        $this->actingAs($user);
        foreach ($assets as $asset) {
            $this->get(route('customer.purchases.preview', [$access, $asset]))->assertOk();
        }

        $order = Order::factory()->create(['user_id' => $user->id]);
        $newItem = OrderItem::factory()->create(['order_id' => $order->id,
            'media_collection_id' => $collection->id, 'media_asset_id' => null, 'item_type' => 'photo',
            'metadata' => ['asset_uuids' => $assets->pluck('uuid')->all(), 'media_pending' => false]]);
        $this->post(route('customer.checkout.pay', $order), [
            'idempotency_key' => (string) Str::uuid(), 'outcome' => 'approved',
        ])->assertRedirect(route('customer.checkout.show', $order));

        $this->assertSame('paid', $order->fresh()->status->value);
        $this->assertDatabaseCount('payment_attempts', 1);
        $this->assertSame(100, $newItem->mediaEntitlements()->firstOrFail()->assets()->count());
    }

    public function test_payments_keep_the_per_account_limit_and_recover_after_one_minute(): void
    {
        config(['payments.driver' => 'fake']);
        $this->freezeTime();
        $user = User::factory()->customer()->create();
        $order = Order::factory()->create(['user_id' => $user->id]);
        $this->actingAs($user);
        for ($index = 0; $index < 10; $index++) {
            $this->post(route('customer.checkout.pay', $order), [
                'idempotency_key' => (string) Str::uuid(), 'outcome' => 'declined',
            ])->assertRedirect();
        }
        $this->post(route('customer.checkout.pay', $order), [
            'idempotency_key' => (string) Str::uuid(), 'outcome' => 'approved',
        ])->assertStatus(429)->assertHeader('Retry-After');
        $this->assertSame('draft', $order->fresh()->status->value);
        $this->assertDatabaseCount('payment_attempts', 10);

        $other = User::factory()->customer()->create();
        $otherOrder = Order::factory()->create(['user_id' => $other->id]);
        $this->actingAs($other)->post(route('customer.checkout.pay', $otherOrder), [
            'idempotency_key' => (string) Str::uuid(), 'outcome' => 'declined',
        ])->assertRedirect();

        $this->travel(61)->seconds();
        $this->actingAs($user)->post(route('customer.checkout.pay', $order), [
            'idempotency_key' => (string) Str::uuid(), 'outcome' => 'approved',
        ])->assertRedirect(route('customer.checkout.show', $order));
        $this->assertSame('paid', $order->fresh()->status->value);
    }
}
