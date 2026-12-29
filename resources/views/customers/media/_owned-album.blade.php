@php
    $params = ['kind' => $album['kind'], 'event' => $album['event']->uuid, 'routine' => $album['routine'] ?? null, 'media' => $filter];
    $url = $album['can_browse'] ? route('customer.media.library.show', $params) : route('customer.media.index', ['event' => $album['event']->uuid]).'#add-competition';
    if ($filter === 'videos' && !empty($album['stream_url'])) $url = $album['stream_url'];
    $image = $album['thumbnail_url'] ?? null;
    $logo = $album['kind'] === 'concert' ? $album['event']->studio?->logoUrl() : $album['event']->crewLogoUrl();
    $downloadable = collect($album['downloadable'] ?? [])->filter(fn($entry) => $filter === 'all' || $entry['asset']->media_type->value === ($filter === 'photos' ? 'photo' : 'video'));
    $downloadUrl = null;
    if ($downloadable->count() === 1 && empty($album['stream_url'])) {
        $entry = $downloadable->first();
        $downloadUrl = route('customer.purchases.download', [$entry['entitlement'], $entry['asset']]);
    } elseif ($downloadable->isNotEmpty()) {
        $downloadUrl = route('customer.media.library.show', $params).'#album-downloads';
    } elseif (!empty($album['stream_url']) && $filter !== 'photos') {
        $downloadUrl = $album['stream_url'].'#download-all';
    }
@endphp
<article class="card gallery-navigation-card gallery-hover-card owned-album">
    <a href="{{ $url }}">
        <div class="gallery-nav-image {{ !$image ? 'is-logo' : '' }}">@if($image || $logo)<img loading="lazy" src="{{ $image ?: $logo }}" alt="">@else<span aria-hidden="true">{{ mb_substr($album['title'], 0, 1) }}</span>@endif</div>
        <div class="gallery-nav-body"><h3 class="gallery-nav-title">{{ $album['title'] }}</h3><p class="gallery-nav-subtitle">{{ $album['subtitle'] ?? $album['event']->event_date?->format('j M Y') }}</p>@if($album['is_preview'])<span>Sample</span>@endif</div>
        <div class="gallery-nav-footer"><span class="gallery-nav-action">{{ $album['can_browse'] ? 'View media →' : 'Add event login to view →' }}</span></div>
    </a>
    @if($downloadUrl)<x-gallery-download-icon :href="$downloadUrl" :label="'Download '.$album['title']" />@endif
</article>
