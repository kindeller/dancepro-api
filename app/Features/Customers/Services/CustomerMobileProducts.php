<?php

namespace App\Features\Customers\Services;

use App\Features\Concerts\Models\Concert;
use App\Features\Media\Services\MediaCommerceSettings;
use App\Features\Media\Services\MediaPriceLists;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;

class CustomerMobileProducts
{
    public function __construct(private readonly MediaPriceLists $prices, private readonly MediaCommerceSettings $settings) {}

    public function competition(User $user, SchedulingEvent $event, array $gallery): array
    {
        $item = ($gallery['selected']['kind'] ?? null) === 'item' ? $gallery['selected']['uuid'] : null;
        $quote = app(CustomerCompetitionCart::class)->forEvent($user, $event);
        $available = $item && (($gallery['photos']?->total() ?? 0) > 0 || app(CustomerCompetitionCart::class)->videoAvailable($event, $item));

        return ['currency' => 'AUD', 'products' => collect(['photo' => 'Individual photos', 'routine_video' => 'Individual video', 'routine_package' => 'Photo & video package'])->map(fn ($label, $product) => [
            'product' => $product, 'title' => $label, 'item_uuid' => $item,
            'amount' => $product === 'routine_package' && $item ? app(CustomerCompetitionCart::class)->packagePrice($user, $event, $item) : $this->prices->competitionPrice($event, 'competition_'.$product, $item),
            'can_order' => (bool) (in_array($product, ['photo', 'routine_package']) ? ($gallery['photos']?->total() ?? 0) > 0 : $available),
            'best_value' => $product === 'routine_package'])->values()->all(),
            'owned' => $quote['owned'],
            'selections' => $quote['selections']->where('item_uuid', $item)->map(fn ($s) => ['product' => $s->product, 'photo_uuid' => $s->photo_uuid, 'in_cart' => $s->in_cart, 'is_favourite' => $s->is_favourite])->values()->all(),
            'bulk_discounts' => $this->discounts()];
    }

    public function concert(User $user, Concert $concert, $album): array
    {
        $principal = app(StudioPrincipalPhotoPricing::class)->eligible($user, $concert->studio);
        $quote = app(CustomerConcertPhotoCart::class)->forStudio($user, $concert->studio);

        return ['currency' => 'AUD', 'products' => [['product' => 'concert_photo', 'title' => 'Individual photos',
            'amount' => $principal ? StudioPrincipalPhotoPricing::PRICE : $this->prices->concertPrice($concert, $album)]],
            'selections' => $quote['selections']->where('concert_id', $concert->id)->map(fn ($s) => ['asset_uuid' => $s->asset?->uuid, 'in_cart' => $s->in_cart, 'is_favourite' => $s->is_favourite])->values()->all(),
            'bulk_discounts' => $principal ? [] : $this->discounts()];
    }

    private function discounts(): array
    {
        return collect(range(1, 4))->map(fn ($n) => ['threshold_amount' => $this->settings->get("bulk_{$n}_threshold"), 'percent' => $this->settings->get("bulk_{$n}_percent")])->all();
    }
}
