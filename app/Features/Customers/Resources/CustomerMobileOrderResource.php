<?php

namespace App\Features\Customers\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerMobileOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['uuid' => $this->uuid, 'number' => $this->displayNumber(), 'status' => $this->status->value,
            'currency' => $this->currency, 'total_amount' => $this->total_amount, 'tax_amount' => $this->tax_amount,
            'placed_at' => $this->placed_at?->toIso8601String(), 'paid_at' => $this->paid_at?->toIso8601String(),
            'items' => $this->items->map(fn ($item) => [
                'title' => $item->snapshot_display_name ?: $item->snapshot_filename ?: $item->mediaCollection?->name ?: 'Media item',
                'type' => $item->item_type, 'quantity' => $item->quantity, 'total_amount' => $item->total_price_amount,
                'entitlements' => $item->mediaEntitlements->map(fn ($entitlement) => [
                    'uuid' => $entitlement->uuid, 'media_type' => $entitlement->media_type,
                    'state' => $entitlement->revoked_at ? 'revoked' : (! $entitlement->ready_at ? 'preparing' : ($entitlement->expires_at?->isFuture() ? 'ready' : 'expired')),
                    'ready_at' => $entitlement->ready_at?->toIso8601String(), 'expires_at' => $entitlement->expires_at?->toIso8601String(),
                ])->all(),
            ])->all()];
    }
}
