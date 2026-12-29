<?php

namespace App\Features\Orders\Services;

use App\Features\Concerts\Models\Concert;
use App\Features\Customers\Services\StudioPrincipalPhotoPricing;
use App\Features\Media\Models\MediaAsset;
use App\Features\Orders\Models\Order;
use App\Features\Orders\Models\OrderItem;
use App\Features\Scheduling\Models\SchedulingEvent;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class CustomerOrderPresentation
{
    /** Stored amounts remain the charged-price basis for codes, credits, refunds and tax. */
    public function totals(Order $order): array
    {
        $order->loadMissing('items');
        $discount = $order->items->sum(fn (OrderItem $item) => $this->directorDiscount($order, $item));

        return ['subtotal' => $order->subtotal_amount + $discount, 'director_discount' => $discount];
    }

    public function itemAmount(Order $order, OrderItem $item): int
    {
        return $item->unit_price_amount * $item->quantity + $this->directorDiscount($order, $item);
    }

    private function directorDiscount(Order $order, OrderItem $item): int
    {
        if (($item->metadata['product'] ?? null) !== 'concert_photo') {
            return 0;
        }
        if (array_key_exists('studio_director_discount_per_unit', $item->metadata ?? [])) {
            return (int) $item->metadata['studio_director_discount_per_unit'] * $item->quantity;
        }
        $principal = $item->metadata['principal_price'] ?? null;
        // Older combined checkouts recorded the entitlement in the frozen cart group,
        // rather than on each item. Never infer it from today's studio membership.
        if ($principal === null && $item->unit_price_amount === StudioPrincipalPhotoPricing::PRICE) {
            $key = $item->metadata['cart_group_key'] ?? 'concert:'.($item->metadata['concert_uuid'] ?? '');
            $principal = collect($order->metadata['cart_groups'] ?? [])->contains(fn (array $group) => $group['kind'] === 'concert' && 'concert:'.$group['source_uuid'] === $key
                && ($group['subtotal'] ?? 0) > 0 && ($group['bulk_eligible_subtotal'] ?? null) === 0);
        }

        return $principal ? StudioPrincipalPhotoPricing::DISCOUNT * $item->quantity : 0;
    }

    public function paginate(Order $order): LengthAwarePaginator
    {
        $rows = $this->rows($order);
        $page = max(1, LengthAwarePaginator::resolveCurrentPage('items_page'));

        return (new LengthAwarePaginator($rows->forPage($page, 50)->values(), $rows->count(), 50, $page,
            ['path' => request()->url(), 'pageName' => 'items_page']))->withQueryString()->fragment('order-items');
    }

    public function snapshot(Order $order): void
    {
        foreach ($this->rows($order) as $row) {
            foreach ($row['items'] as $item) {
                if (! isset($item->metadata['presentation'])) {
                    $item->update(['metadata' => ($item->metadata ?? []) + ['presentation' => $row['display']]]);
                }
            }
        }
    }

    public function rows(Order $order): Collection
    {
        $order->loadMissing('items.mediaCollection.concert.studio', 'items.mediaAsset.collection.concert.studio');
        $references = $order->items->mapWithKeys(fn ($item) => [$item->id => app(OrderFinancials::class)->event($order, $item)]);
        $concerts = Concert::with('studio')->whereIn('uuid', $references->filter(fn ($ref) => ($ref[0] ?? null) === 'concert')->pluck(1))->get()->keyBy('uuid');
        $events = SchedulingEvent::whereIn('uuid', $references->filter(fn ($ref) => ($ref[0] ?? null) === 'competition')->pluck(1))->get()->keyBy('uuid');
        $coverUuids = $order->items->map(fn ($item) => $item->metadata['asset_uuids'][0] ?? null)->filter();
        $covers = MediaAsset::whereIn('uuid', $coverUuids)->get()->keyBy('uuid');

        return $order->items->groupBy(function (OrderItem $item) use ($references): string {
            // Photo/video components of the same package remain one customer-facing line.
            return isset($item->metadata['selection_key'])
                ? json_encode([$references[$item->id], $item->metadata['selection_key']]) : 'item:'.$item->id;
        })->map(function (Collection $items) use ($order, $references, $concerts, $events, $covers): array {
            $item = $items->first();
            [$kind, $uuid] = $references[$item->id] ?? [null, null];
            $event = $kind === 'concert' ? $concerts->get($uuid) : $events->get($uuid);
            $asset = $items->pluck('mediaAsset')->filter()->first()
                ?? $covers->get($item->metadata['asset_uuids'][0] ?? '');
            $product = $item->metadata['product'] ?? $item->item_type;
            $display = $item->metadata['presentation'] ?? [
                'studio' => $kind === 'concert' ? $event?->studio?->name : null,
                'event' => $event?->name,
                'date' => $event?->event_date?->format('j M Y'),
                'section' => $item->mediaCollection?->metadata['section_label'] ?? null,
                'title' => $item->snapshot_display_name,
                'product' => match ($product) {
                    'concert_photo' => 'Individual concert photo', 'photo' => 'Individual photo',
                    'routine_photos' => 'All routine photos', 'routine_video' => 'Routine video',
                    'routine_package' => 'Routine package', default => ucfirst($product),
                },
                'filename' => in_array($product, ['photo', 'concert_photo']) ? $item->snapshot_filename : null,
            ];
            $preview = null;
            if ($asset && $event) {
                if ($kind === 'concert' && $asset->media_type->value === 'photo') {
                    $preview = route('customer.concerts.photos.image', ['concert' => $event, 'asset' => $asset]);
                } elseif ($kind === 'competition' && ($photo = $asset->metadata['programme_photo_file_uuid'] ?? null)) {
                    $preview = route('customer.competitions.image', ['schedulingEvent' => $event, 'photo' => $photo]);
                }
            }

            return ['items' => $items, 'display' => $display, 'preview' => $preview,
                'quantity' => $items->max('quantity'),
                'amount' => $items->sum(fn ($line) => $this->itemAmount($order, $line)),
                'pending' => $items->contains(fn ($line) => (bool) ($line->metadata['media_pending'] ?? false))];
        })->values();
    }
}
