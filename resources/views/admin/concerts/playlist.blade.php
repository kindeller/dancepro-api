@extends('layouts.public', ['title' => 'Preview · '.$concert->eventName()])
@section('content')
<section class="section">
    <div class="container">
        <a href="{{ route('admin.concerts.edit', $concert) }}">← Back to concert videos</a>
        <h1>{{ $concert->eventName() }}</h1>
        <p>Staff preview · {{ $concert->studio->name }} · {{ $concert->event_date?->format('j M Y') }}</p>
        @php($playerScriptAvailable = file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @if($assets->isEmpty())
            <p>No videos are currently visible in this playlist.</p>
        @else
            @include('public.concerts._media-player')
        @endif
    </div>
</section>
@endsection
@push('scripts')
    @if($assets->isNotEmpty() && $playerScriptAvailable)
        @vite('resources/js/concert-player.js')
    @endif
@endpush
