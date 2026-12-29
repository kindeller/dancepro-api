<?php

namespace App\Features\Customers\Services;

use App\Features\Media\Models\MediaAsset;
use App\Models\User;

class CustomerMobileLibrary
{
    public function __construct(private readonly CustomerPurchasedMedia $purchases, private readonly CustomerGallery $gallery, private readonly CustomerMobileEventCards $cards, private readonly PhotoDeliveryUrls $photos) {}

    public function groups(User $user, string $media = 'all'): array
    {
        return $this->gallery->groups($user, $this->purchases->forUser($user), ['photos' => [], 'videos' => []])
            ->map(fn (array $group) => [
                'key' => $group['key'], 'title' => $group['title'], 'date' => $group['date'], 'logo_url' => $group['logo'],
                'albums' => $group['albums']->filter(fn (array $album) => $media === 'all' || in_array($media, $album['types'], true))->map(function (array $album): array {
                    $cover = ($album['folders'] ?? collect())->firstWhere('uuid', $album['routine'] ?? null)['cover'] ?? null;
                    $cover ??= ($album['folders'] ?? collect())->pluck('cover')->filter()->first();

                    return ['event_uuid' => $album['event']->uuid, 'kind' => $album['kind'], 'title' => $album['title'],
                        'subtitle' => $album['subtitle'], 'routine_uuid' => $album['routine'], 'types' => array_values($album['types']),
                        'can_browse' => $album['can_browse'],
                        'thumbnail_url' => $cover ? $this->photos->library($album['kind'], $album['event'], $cover, $cover->media_type->value === 'photo' ? 'cover' : 'thumbnail') : null,
                        'has_concert_video' => isset($album['stream_url'])]
                        + ($album['kind'] === 'concert' ? $this->cards->studio($album['event']) : []);
                })->values()->all(),
            ])->filter(fn (array $group) => $group['albums'] !== [])->values()->all();
    }

    public function ownedAlbum(User $user, string $kind, string $event, ?string $routine = null, string $media = 'all'): array
    {
        $owned = $this->purchases->forUser($user);
        $card = collect([...$owned['photos'], ...$owned['videos']])
            ->first(fn (array $entry) => $entry['kind'] === $kind && $entry['event']->uuid === $event);
        abort_unless($card || ($kind === 'concert' && $this->purchases->hasAddedVideo($user, $event)), 404);
        abort_unless($card['can_browse'] ?? true, 403);

        return $this->purchases->albumForUser($user, $kind, $event, $routine, $media);
    }

    public function album(User $user, string $kind, string $event, ?string $routine, string $media, int $page): array
    {
        $album = $this->ownedAlbum($user, $kind, $event, $routine, $media);
        $assets = $album['assets'];

        return ['event' => ['uuid' => $album['event']->uuid, 'kind' => $kind, 'name' => $album['title']]
            + ($kind === 'concert' ? $this->cards->studio($album['event']) : []),
            'title' => $album['selectedFolder']['title'] ?? $album['title'],
            'folders' => $album['folders']->map(fn (array $folder) => [
                'uuid' => $folder['uuid'], 'title' => $folder['title'], 'context' => $folder['context'], 'types' => $folder['types'],
            ])->all(),
            'has_concert_video' => $album['concertVideoUrl'] !== null,
            'items' => $assets->forPage($page, 48)->map(function (MediaAsset $asset) use ($album, $kind, $event): array {
                $entitlement = $album['entitlementByAsset']->get($asset->id);
                $active = $entitlement && $entitlement->ready_at && ! $entitlement->revoked_at && $entitlement->expires_at?->isFuture();
                $download = $album['downloads']->get($asset->id);

                return ['uuid' => $asset->uuid, 'title' => $asset->display_name ?: $asset->original_filename,
                    'media_type' => $asset->media_type->value, 'size_bytes' => $asset->size_bytes,
                    'original_sha256' => $asset->media_type->value === 'photo' && is_string($asset->metadata['sha256'] ?? null)
                        && preg_match('/^[a-f0-9]{64}$/', $asset->metadata['sha256']) ? $asset->metadata['sha256'] : null,
                    'entitlement_uuid' => $entitlement?->uuid, 'ready_at' => $entitlement?->ready_at?->toIso8601String(), 'expires_at' => $entitlement?->expires_at?->toIso8601String(),
                    'can_preview' => $active && $asset->media_type->value === 'photo',
                    'thumbnail_url' => $asset->media_type->value === 'photo' ? $this->photos->library($kind, $album['event'], $asset, 'thumbnail') : null,
                    'preview_url' => $active && $asset->media_type->value === 'photo' ? $this->assetUrl('library.preview', $kind, $event, $asset) : null,
                    'download_url' => $active ? route('api.v1.customer.gallery.download', [$entitlement->uuid, $asset->uuid]) : null,
                    'mobile_version_url' => $active && $asset->media_type->value === 'video' ? route('api.v1.customer.gallery.mobile-version', [$entitlement->uuid, $asset->uuid]) : null,
                    'mobile_version_download_url' => $active && $asset->media_type->value === 'video' ? route('api.v1.customer.gallery.mobile-version', [$entitlement->uuid, $asset->uuid, 'intent' => 'download']) : null,
                    'download_requests' => $download?->download_count ?? 0];
            })->values()->all(),
            'page' => $page, 'last_page' => max(1, (int) ceil($assets->count() / 48)), 'total' => $assets->count()];
    }

    private function assetUrl(string $route, string $kind, string $event, MediaAsset $asset): string
    {
        return route('api.v1.customer.'.$route, ['kind' => $kind, 'event' => $event, 'asset' => $asset->uuid]);
    }
}
