@extends('layouts.public', ['title' => $title.' · My Gallery', 'footerLabel' => 'DancePro Media'])
@section('headerParentUrl', route('customer.media.index', ['tab' => 'gallery']))

@push('styles')
@include('customers.media._gallery-styles')
@endpush

@section('content')
@php
$mediaFilter = $mediaFilter ?? 'all';
@endphp
<section class="hero"><div class="container">@include('customers._heading', ['headingImageUrl' => $kind === 'concert' ? $event->studio?->logoUrl() : $event->crewLogoUrl(), 'eyebrow' => 'My Gallery', 'heading' => $title, 'description' => $event->event_date?->format('j M Y')])</div></section>
<section class="section"><div class="container">
    @if(session('status'))<p class="library-note" role="status">{{ session('status') }}</p>@endif
    @php
        $galleryBreadcrumbs = [
            ['label' => 'My Gallery', 'url' => route('customer.media.index', ['tab' => 'gallery'])],
            ['label' => $title, 'url' => route('customer.media.library.show', ['kind' => $kind, 'event' => $event->uuid, 'media' => $mediaFilter])],
        ];
        if ($selectedFolder ?? null) $galleryBreadcrumbs[] = ['label' => $selectedFolder['title']];
    @endphp
    <x-gallery-breadcrumbs :items="$galleryBreadcrumbs" />
    @unless($is_preview)
        @if($selectedFolder ?? null)<p class="eyebrow">{{ $selectedFolder['context'] }}</p><h2>{{ $selectedFolder['title'] }}</h2>@endif
        @if(($concertVideoUrl ?? null) && $mediaFilter !== 'photos')<div class="owned-gallery-actions owned-video-action"><a class="button" href="{{ $concertVideoUrl }}">Stream &amp; download this video</a></div>@endif
    @endunless
    @if($is_preview)
        <p>Sample layout using local review media. This is not a purchase or download.</p>
        <div class="owned-photo-grid">@foreach($items as $item)<article class="card">@if(isset($item['preview_url']))<a href="{{ $item['preview_url'] }}" data-gallery-preview><div class="owned-photo-image"><img loading="lazy" src="{{ $item['thumbnail_url'] }}" alt="Sample photo"></div></a>@elseif($item['thumbnail_url'])<div class="owned-photo-image"><img src="{{ $item['thumbnail_url'] }}" alt="Concert media sample"></div>@endif</article>@endforeach</div>
    @elseif($kind === 'competition' && !($selectedFolder ?? null))
        <div class="gallery-navigation-grid">
        @foreach($folders->filter(fn($folder) => $mediaFilter === 'all' || in_array($mediaFilter, $folder['types'])) as $folder)
            @php
$album = ['kind' => $kind, 'event' => $event, 'title' => $folder['title'], 'subtitle' => $folder['context'], 'routine' => $folder['uuid'], 'can_browse' => true, 'is_preview' => false, 'downloadable' => $folder['downloadable'], 'thumbnail_url' => $folder['cover'] ? route('customer.media.library.thumbnail', ['kind' => $kind, 'event' => $event->uuid, 'asset' => $folder['cover']->uuid, 'size' => 'cover']) : null];
@endphp
            @include('customers.media._owned-album', ['filter' => $mediaFilter])
        @endforeach
        </div>
    @else
        @php
            $readyAssets = $assets->filter(fn($asset) => ($access = $entitlementByAsset->get($asset->id)) && $access->expires_at?->isFuture());
            $zipPhotos = $readyAssets->filter(fn($asset) => $asset->media_type->value === 'photo');
            $offerZip = $zipPhotos->count() > (($selectedFolder ?? null) ? 1 : 10);
        @endphp
        <div id="album-downloads">
            @if($offerZip && $zipPhotos->count() <= 1000 && !$zipPhotos->contains(fn($asset) => !$asset->size_bytes) && $zipPhotos->sum('size_bytes') <= 995000000)
                <div class="owned-gallery-actions"><a class="button secondary" href="{{ route('customer.media.library.download-all', ['kind' => $kind, 'event' => $event->uuid, 'routine' => $selectedFolder['uuid'] ?? null]) }}">Download photos as ZIP</a></div>
            @elseif($offerZip)<p>Use individual downloads below, or open <a href="{{ route('customer.media.orders.index') }}">My Orders</a> for photo ZIPs split into parts no larger than 1 GB.</p>@endif
        <div class="owned-photo-grid">
        @foreach($assets as $asset)
            @php
                $entitlement = $entitlementByAsset->get($asset->id);
                $canDownload = $entitlement && $entitlement->expires_at?->isFuture();
                $download = $downloads->get($asset->id);
                $downloadUrl = $canDownload ? route('customer.purchases.download', [$entitlement, $asset]) : null;
                $isPhoto = $asset->media_type->value === 'photo';
                $previewUrl = $isPhoto && $canDownload ? route('customer.purchases.preview', [$entitlement, $asset]) : null;
                $thumbnail = $asset->thumbnail_storage_disk && $asset->thumbnail_storage_key ? route('customer.media.library.thumbnail', ['kind' => $kind, 'event' => $event->uuid, 'asset' => $asset->uuid]) : $previewUrl;
                $label = $asset->display_name ?: $asset->original_filename;
            @endphp
            <article class="card">
                <div class="owned-photo-image">
                    @if($previewUrl)<a href="{{ $previewUrl }}" data-gallery-preview data-preview-download="{{ $downloadUrl }}" aria-label="Preview {{ $label }}">@if($thumbnail)<img loading="lazy" src="{{ $thumbnail }}" alt="{{ $label }}">@endif</a>
                    @elseif($thumbnail)<img loading="lazy" src="{{ $thumbnail }}" alt="{{ $label }}">
                    @else<span style="color:white">{{ $isPhoto ? 'Photo' : 'Video' }}</span>@endif
                    @if($downloadUrl)<x-gallery-download-icon :href="$downloadUrl" :label="'Download '.$label" :downloaded="(bool) $download" />@endif
                </div>
                <p class="owned-photo-title">{{ $label }}</p>
                @if($canDownload)<p class="meta" style="padding:0 12px">Download before {{ $entitlement->expires_at->format('j M Y') }}</p>@endif
                @if($download)<p class="meta" style="padding:0 12px">Download requested {{ $download->download_count }} {{ Str::plural('time', $download->download_count) }} · {{ $download->last_download_at?->format('j M Y') }}</p>@endif
                @if($entitlement && !$canDownload)<p class="meta" style="padding:0 12px">Download period ended. <a href="{{ route('customer.media.help', ['type' => 'download_reactivation', 'order' => $entitlement->orderItem?->order_id, 'entitlement' => $entitlement->id]) }}">Request reactivation</a></p>@endif
            </article>
        @endforeach
        </div>
        </div>
        @if($assets->isEmpty() && !($concertVideoUrl ?? null))<div class="empty"><h2>No files available</h2><p>Check My Orders for preparing media and access dates, or contact us through My Messages.</p></div>@endif
    @endif
</div></section>
<x-gallery-photo-viewer />
@endsection
