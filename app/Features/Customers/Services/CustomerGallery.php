<?php

namespace App\Features\Customers\Services;

use App\Models\User;
use Illuminate\Support\Collection;

class CustomerGallery
{
    public function __construct(private readonly CustomerConcertAccess $concertAccess) {}

    public function groups(User $user, array $purchases, array $examples): Collection
    {
        $events = collect([...$purchases['photos'], ...$purchases['videos']])
            ->unique(fn (array $entry) => $entry['kind'].':'.$entry['event']->uuid)->keyBy(fn (array $entry) => $entry['kind'].':'.$entry['event']->uuid);
        foreach ($this->concertAccess->grants($user)->with('concert.studio', 'codeGroup')->get() as $grant) {
            $concert = $grant->concert;
            if (! $concert || ! $concert->hasReleasedVideo() || ! $this->concertAccess->matches($grant, $concert)) {
                continue;
            }
            $key = 'concert:'.$concert->uuid;
            $entry = $events->get($key, ['event' => $concert, 'kind' => 'concert', 'title' => $concert->name,
                'can_browse' => true, 'thumbnail_url' => null, 'is_preview' => false, 'folders' => collect()]);
            $entry['stream_url'] = route('concerts.show', $concert);
            $events->put($key, $entry);
        }
        foreach ([...$examples['photos'], ...$examples['videos']] as $example) {
            $key = $example['kind'].':'.$example['event']->uuid;
            if (! $events->has($key)) {
                $events->put($key, $example);
            }
        }

        return $events->sortByDesc(fn (array $entry) => $entry['event']->event_date?->timestamp ?? 0)
            ->groupBy(fn (array $entry) => $entry['kind'] === 'concert' ? 'studio:'.$entry['event']->studio_id : 'competition:'.$entry['event']->uuid)
            ->map(function (Collection $entries, string $key): array {
                $entry = $entries->first();
                $event = $entry['event'];
                $concert = $entry['kind'] === 'concert';
                $albums = $entries->flatMap(function (array $entry): array {
                    $folders = $entry['folders'] ?? collect();
                    if ($entry['kind'] === 'concert' || $entry['is_preview']) {
                        $types = $folders->flatMap(fn ($folder) => $folder['types'])->unique()->values()->all();
                        if (isset($entry['stream_url']) || ($entry['is_preview'] && $entry['kind'] === 'concert')) {
                            $types[] = 'videos';
                        }
                        if ($entry['is_preview'] && $entry['kind'] === 'competition') {
                            $types[] = 'photos';
                        }

                        return [$entry + ['routine' => null, 'types' => array_unique($types),
                            'subtitle' => $entry['event']->event_date?->format('j M Y'),
                            'downloadable' => $folders->flatMap(fn ($folder) => $folder['downloadable'])->unique('asset.id')->values()]];
                    }

                    return $folders->map(function (array $folder) use ($entry): array {
                        $cover = $folder['cover'];

                        return array_replace($entry, ['title' => $folder['title'], 'routine' => $folder['uuid'],
                            'subtitle' => $folder['context'], 'types' => $folder['types'], 'downloadable' => $folder['downloadable'],
                            'thumbnail_url' => $cover ? route('customer.media.library.thumbnail', [
                                'kind' => $entry['kind'], 'event' => $entry['event']->uuid, 'asset' => $cover->uuid, 'size' => 'cover']) : null]);
                    })->all();
                })->values();

                return ['key' => $key, 'title' => $concert ? ($event->studio?->name ?? 'Concerts') : $entry['title'],
                    'date' => $concert ? null : $event->event_date?->format('j M Y'),
                    'logo' => $concert ? $event->studio?->logoUrl() : $event->crewLogoUrl(),
                    'albums' => $albums];
            })->values();
    }
}
