<?php

namespace App\Features\Customers\Services;

use App\Features\Concerts\Models\Concert;
use App\Features\Programmes\Services\CompetitionCustomerPreview;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;

class CustomerMobileEventCards
{
    private array $covers = [];

    public function __construct(private readonly CustomerConcertGallery $concerts, private readonly CustomerCompetitionAccess $competitions, private readonly CompetitionCustomerPreview $competitionGallery, private readonly PhotoDeliveryUrls $images) {}

    public function cover(User $user, SchedulingEvent|Concert $event, string $kind): ?string
    {
        $key = $user->uuid.':'.$kind.':'.$event->uuid;
        if (array_key_exists($key, $this->covers)) {
            return $this->covers[$key];
        }
        if ($event instanceof Concert) {
            $gallery = $this->concerts;
            $asset = $gallery->allows($user, $event) ? $gallery->parentCoverAsset($event) : null;
            $cover = $asset ? $this->images->concert($event, $asset, 'cover')
                : ($event->coverImageForDisplay() ?: $event->studio?->logoUrl());
        } else {
            $cover = $event->crewLogoUrl();
            if ($this->competitions->allows($user, $event)) {
                $data = $this->competitionGallery->browse($event, null, 'api.v1.customer.competitions.image');
                $cover = $data['coverUrl'];
                if ($cover === $event->crewLogoUrl() && ($uuid = collect($data['children'])->pluck('cover_uuid')->filter()->first())) {
                    $cover = $this->images->competition($event, $uuid, 'cover');
                }
            }
        }

        return $this->covers[$key] = $cover;
    }

    public function photoGallery(User $user, Concert $concert): array
    {
        $gallery = $this->concerts;
        $allowed = $gallery->allows($user, $concert);
        $native = $allowed && $gallery->hasNativeAlbums($concert);
        $external = $allowed && ! $native ? $concert->galleryForDisplay() : null;

        return ['type' => $native ? 'native' : ($external ? 'external' : 'none'),
            'external_url' => $external,
            'url' => $native ? route('api.v1.customer.concerts.photos.show', $concert) : $external];
    }

    public function studio(Concert $concert): array
    {
        return ['studio_uuid' => $concert->studio?->uuid, 'studio_name' => $concert->studio?->name];
    }
}
