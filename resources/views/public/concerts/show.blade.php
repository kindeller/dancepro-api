@extends('layouts.public')

@section('content')
<section class="hero"><div class="container">@include('customers._heading', ['headingImageUrl' => $concert->studio->logoUrl(), 'eyebrow' => $concert->studio->name, 'heading' => $concert->eventName(), 'description' => $concert->description ?: 'Watch or download your released concert media.'])<div class="meta" style="color:#d9e8ee">{{ $concert->event_date?->format('j F Y') }} @if($concert->venue_name) · {{ $concert->venue_name }} @endif</div></div></section>
<section class="section"><div class="container">
@php
    $assets = $concert->mediaCollections->flatMap->assets->filter(fn ($asset) => $asset->media_type === \App\Features\Media\Support\MediaType::Video)->values();
    $collections = $concert->mediaCollections;
    $playerScriptAvailable = file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot'));
    $streamUrls = $assets->mapWithKeys(fn ($asset) => [$asset->uuid => route('concerts.media.stream', [$concert, $asset])]);
    $playbackUrls = $assets->mapWithKeys(fn ($asset) => [$asset->uuid => route('concerts.media.playback', [$concert, $asset])]);
@endphp
@include('public.concerts._media-player')
@include('public.concerts._resources')
</div></section>
@endsection

@push('scripts')
@if($assets->isNotEmpty())
    @if($playerScriptAvailable)
        @vite('resources/js/concert-player.js')
    @endif
@endif
@endpush
