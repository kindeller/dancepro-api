<?php

namespace App\Features\Customers\Services;

use App\Models\User;

class CustomerMobileShopping
{
    public function __construct(private readonly CustomerAccountMediaSelections $selections, private readonly PhotoDeliveryUrls $images) {}

    public function page(User $user, string $mode): array
    {
        $page = $this->selections->forUser($user, $mode);

        return ['mode' => $mode, 'counts' => $this->selections->counts($user), 'currency' => 'AUD',
            'subtotal_amount' => $page['subtotal'], 'discount_amount' => $page['discount'], 'total_amount' => $page['total'],
            'director_discount_amount' => $page['directorDiscount'],
            'groups' => $page['groups']->map(fn ($group) => $this->group($group))->all()];
    }

    private function group(array $group): array
    {
        return ['kind' => $group['kind'], 'event_uuid' => $group['event']->uuid, 'title' => $group['title'],
            'date' => $group['date']?->toDateString(), 'logo_url' => $group['logo'] ?? null,
            'date_range' => $group['kind'] === 'competition' ? $group['event']->dateRange() : null,
            'studio_uuid' => $group['studio']->uuid ?? null, 'studio_name' => $group['studio']->name ?? null, 'scope' => $group['scope'] ?? 'event',
            'cart_group' => $group['kind'].':'.(($group['scope'] ?? '') === 'studio' ? $group['studio']->uuid : $group['event']->uuid),
            'subtotal_amount' => $group['subtotal'], 'discount_amount' => $group['discount'], 'total_amount' => $group['total'],
            'display_subtotal_amount' => $group['displaySubtotal'] ?? $group['subtotal'],
            'director_discount_amount' => $group['directorDiscount'] ?? 0, 'principal_price' => $group['principalPrice'] ?? false,
            'discount_percent' => $group['discount_percent'],
            'selections' => $group['selections']->map(function ($selection) use ($group): array {
                $detail = $group['details'][$selection->id] ?? [];
                $event = $group['kind'] === 'competition' ? $group['event'] : $selection->concert;
                $photo = $selection->photo_uuid ?? $detail['thumbnail_photo_uuid'] ?? null;
                $folder = $group['kind'] === 'concert' ? $selection->asset?->collection : null;
                $owned = $group['kind'] === 'concert' && $group['ownedAssetIds']->contains($selection->media_asset_id);

                return ['kind' => $group['kind'], 'event_uuid' => $event->uuid,
                    'product' => $selection->product ?? 'concert_photo', 'item_uuid' => $selection->item_uuid,
                    'photo_uuid' => $selection->photo_uuid, 'asset_uuid' => $selection->asset?->uuid,
                    'folder_uuid' => $folder?->uuid, 'folder_name' => $folder?->name,
                    'photo_filename' => $group['kind'] === 'competition' ? ($detail['photo_filename'] ?? null)
                        : ($selection->asset?->original_filename ?: $selection->asset?->display_name),
                    'title' => $detail['competitor'] ?? $selection->asset?->display_name ?? $selection->asset?->original_filename,
                    'section' => $detail['section'] ?? null,
                    'is_owned' => $group['kind'] === 'concert' ? $owned : null,
                    'can_add' => $group['kind'] === 'concert' ? ! $owned : ($detail['can_add'] ?? true),
                    'in_cart' => $selection->in_cart, 'is_favourite' => $selection->is_favourite,
                    'amount' => $group['lineAmounts'][$selection->id] ?? null,
                    'display_amount' => $group['displayLineAmounts'][$selection->id] ?? $group['lineAmounts'][$selection->id] ?? null,
                    'preview_url' => $photo ? $this->images->competition($event, $photo, 'preview')
                        : ($selection->asset ? $this->images->concert($event, $selection->asset, 'preview') : null),
                    'thumbnail_url' => $photo ? $this->images->competition($event, $photo, 'thumbnail')
                        : ($selection->asset ? $this->images->concert($event, $selection->asset, 'thumbnail') : null)];
            })->all()];
    }
}
