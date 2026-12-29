@extends('layouts.admin', ['title' => 'Concert videos', 'heading' => $item->title ?: 'Concert videos', 'subheading' => $event->studio->name.' · '.$event->event_date->format('j M Y').' · '.$item->venue_name])
@section('content')
<div class="toolbar">
    <a href="{{ route('admin.concerts.index') }}">← Concert videos</a>
    <div class="actions">
        @can('manageScheduling')
            <a class="button secondary" href="{{ route('admin.concert-bookings.show', $item->booking) }}">Booking</a>
            <a class="button secondary" href="{{ route('admin.concert-tracker.tasks.show', [$event, 'video_uploaded']) }}">Upload checks &amp; studio files</a>
            <a class="button secondary" href="{{ route('admin.concert-tracker.tasks.show', [$event, $review->revision ? 'director_corrections' : 'approval_link_email']) }}">{{ $review->revision ? 'Corrections' : 'Approval email' }}</a>
        @endcan
        @if($uploads['batch']?->completed_at && $videos->isNotEmpty())
            <a class="button secondary" href="{{ route('admin.concerts.playlist', $concert) }}" target="_blank" rel="noopener">Preview playlist</a>
        @endif
        @if($concert->isPubliclyAvailable())
            <a class="button" href="{{ route('concerts.show', $concert) }}" target="_blank" rel="noopener">Open customer page</a>
        @endif
    </div>
</div>
<section class="card card-pad">
    <div class="upload-summary">
        @include('admin.concerts._studio_artwork', ['studio' => $event->studio])
        <h2>Latest upload</h2>
        @if($released)
            <span class="badge success">Released by studio · {{ $review->released_at->format('j M Y') }}</span>
        @elseif($review->revision && ! $checksReady)
            <span class="badge attention">Corrections requested</span>
        @elseif($reviewAvailable)
            <span class="badge">Awaiting studio release</span>
        @elseif($uploads['ready'])
            <span class="badge">Ready for approval email</span>
        @else
            <span class="badge">Private</span>
        @endif
    </div>
    @if($review->released_at && ! $released)
        <p class="notice">The studio released an earlier batch. These files have not been released.</p>
    @endif
    @if(! $uploads['batch'])
        <p class="muted">No videos yet. Select this event in the Mac uploader to send the edited concert.</p>
    @elseif(! $uploads['batch']->completed_at)
        <p>{{ $uploads['verified'] }} of {{ $uploads['queued'] }} files verified. Finish the batch in the Mac uploader.</p>
        @foreach($uploads['files'] as $file)
            <div class="video-file">{{ $file->original_filename }} <span class="muted">{{ $file->verified_at ? 'Verified' : 'Waiting' }}</span></div>
        @endforeach
    @else
        @php($studioCount = $videos->filter(fn ($video) => isset($video->metadata['studio_event_file_uuid']))->count())
        <p class="muted">
            {{ $uploads['verified'] }} of {{ $uploads['queued'] }} uploader files verified
            @if($studioCount) · {{ $studioCount }} studio {{ Str::plural('file', $studioCount) }} @endif
            · {{ $uploads['batch']->completed_at->format('j M Y, g:i a') }}
        </p>
        @if(! $released && $uploads['blockers'])
            <ul>@foreach($uploads['blockers'] as $blocker)<li>{{ $blocker }}</li>@endforeach</ul>
        @endif
        @foreach($videos as $video)
            @if($video->status->value !== 'available' || ! $video->verified_at)
                <p>{{ $video->original_filename }} · Unavailable</p>
                @continue
            @endif
            <form class="video-file" action="{{ route('admin.concerts.video', [$concert, $video]) }}" method="post">
                @csrf @method('PATCH')
                <label class="video-title">Customer title
                    <input required maxlength="255" name="display_name" value="{{ $video->display_name ?: $video->original_filename }}">
                    @if($video->display_name !== $video->original_filename)<small class="muted">{{ $video->original_filename }}</small>@endif
                    @if(isset($video->metadata['studio_event_file_uuid']))<small class="muted">Studio file</small>@endif
                </label>
                <label>Order<input style="width:90px" type="number" min="0" max="65535" required name="sort_order" value="{{ $video->sort_order ?? 0 }}"></label>
                @if($released && $video->collection->status->value === 'published')
                    <label class="video-visible"><input type="hidden" name="is_visible" value="0"><input type="checkbox" name="is_visible" value="1" @checked($video->is_visible)> Visible</label>
                @endif
                <div class="actions">
                    <a class="button secondary" href="{{ route('admin.concerts.preview', [$concert, $video]) }}" target="_blank" rel="noopener">Preview</a>
                    <button>Save</button>
                </div>
            </form>
        @endforeach
    @endif
</section>
<div class="grid two-col" style="margin-top:20px">
    <section class="card card-pad">
        <h2>Customer access</h2>
        <div class="actions">
            <a href="{{ route('admin.concert-code-groups.index', $concert->studio) }}">Video codes</a>
            <a href="{{ route('customer.concert-family.settings', $concert) }}">Family sharing</a>
            @if($programme = $concert->programForDisplay())<a href="{{ $programme }}" target="_blank" rel="noopener">Event programme</a>@endif
        </div>
        @if($released)
            <p>{{ $concert->isPubliclyAvailable() ? 'Available within the video code access period.' : 'Currently unavailable.' }}</p>
            <form method="post" action="{{ route('admin.concerts.availability', $concert) }}">
                @csrf @method('PATCH')
                <label>Available from<input type="datetime-local" name="available_from" value="{{ old('available_from', $concert->available_from?->format('Y-m-d\TH:i')) }}"></label>
                <label>Available until<input type="datetime-local" name="available_until" value="{{ old('available_until', $concert->available_until?->format('Y-m-d\TH:i')) }}"></label>
                <p class="muted">These dates apply to the whole concert. Access includes a seven-day grace period after the end date. Video codes can expire earlier.</p>
                <button>Save availability</button>
            </form>
        @else
            <p class="muted">The studio reviews and releases the videos in Studio Hub. Availability can be adjusted after release.</p>
        @endif
    </section>
    @include('admin.concerts._cover')
</div>
@endsection

@push('styles')
<style>
    .content .card .actions { justify-content:flex-start;gap:14px;margin-top:10px }
    .upload-summary { display:flex;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:16px }
    .upload-summary h2 { margin-right:auto }
    .upload-summary .concert-studio-artwork { width:126px;height:84px }
    @media(max-width:700px) {
        .upload-summary { display:grid;grid-template-columns:auto minmax(0,1fr);justify-items:start }
        .upload-summary .concert-studio-artwork { grid-area:1/1/3/2;width:84px;height:56px }
        .upload-summary .badge { grid-column:2;max-width:100%;white-space:normal }
        .upload-summary h2:first-child { grid-column:2 }
    }
    .video-file { display:flex;align-items:center;flex-wrap:wrap;gap:14px;border-top:1px solid var(--line);padding:14px 0;overflow-wrap:anywhere }
    .video-title { flex:1 1 260px;min-width:0 }
    .video-visible { display:flex;align-items:center;gap:8px }
    .video-visible input { width:auto;min-height:0 }
</style>
@endpush
