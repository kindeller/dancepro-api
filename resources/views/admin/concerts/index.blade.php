@extends('layouts.admin', ['title' => 'Concert videos', 'heading' => 'Concert videos', 'subheading' => 'Approved events with videography booked. Upload counts refer to the latest batch from the Mac uploader.'])
@section('content')
@include('admin.concerts._filters', ['history' => false])
<div class="card concert-videos">
    <table>
        <thead><tr><th>Studio / concert</th><th>Event date</th><th>Video uploads</th><th>Director review</th><th>Release</th><th>Actions</th></tr></thead>
        <tbody>
        @forelse($events as $event)
            @php
                $item = $event->concertBookingItem;
                $concert = $item->concert;
                $batch = $event->latestConcertVideoBatch;
                $review = $event->concertDirectorReview;
                $released = $batch?->completed_at && $review?->released_at && $review->released_batch_id === $batch->id;
                $available = $concert?->isPubliclyAvailable();
            @endphp
            <tr>
                <td>
                    <div class="concert-studio">
                        @include('admin.concerts._studio_artwork', ['studio' => $event->studio])
                        <div>
                            <strong>{{ $event->studio?->name ?? $event->name }}</strong>
                            <div class="muted">{{ $item->title ?: 'Concert' }} · {{ substr($item->starts_at, 0, 5) }}</div>
                        </div>
                    </div>
                </td>
                <td data-label="Event date">{{ $event->event_date->format('j M Y') }}</td>
                <td data-label="Video uploads">
                    @if(! $concert) <span class="badge attention">Missing record</span>
                    @elseif(! $batch) Not started
                    @elseif($batch->completed_at) {{ $batch->files_count }} uploaded
                    @else {{ $batch->verified_count }} of {{ $batch->files_count }} verified
                    @endif
                </td>
                <td data-label="Director review">
                    @if($released) Approved
                    @elseif($review?->revision && ! $review->corrections_completed_at) Corrections
                    @elseif($batch?->completed_at) Pending
                    @else — @endif
                </td>
                <td data-label="Release">
                    @if($released && $available) <span class="badge success">Released</span>
                    @elseif($released) Outside availability
                    @elseif($available && $review?->released_at) Previous release
                    @else Private @endif
                </td>
                <td>
                    @if(! $event->studio || ($concert && $concert->studio_id !== $event->studio_id))
                        @can('manageScheduling')<a href="{{ route('admin.concert-bookings.show', $item->booking) }}">Check studio</a>@else Check studio @endcan
                    @elseif($concert)
                        <a class="button secondary" href="{{ route('admin.concerts.edit', $concert) }}">Open videos</a>
                    @else
                        @include('admin.concerts._prepare')
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="6">No concert video bookings match these filters.</td></tr>
        @endforelse
        </tbody>
    </table>
    <div class="pagination"><x-admin-pagination :paginator="$events" /></div>
</div>
@endsection

@push('styles')
<style>
    .concert-videos { overflow-x:auto }
    .concert-videos :is(th,td) { vertical-align:middle;text-align:left }
    .concert-videos td:first-child { overflow-wrap:anywhere }
    .concert-studio { display:flex;align-items:center;gap:12px }
    .concert-videos td:last-child { text-align:right }
    .concert-videos .button { white-space:nowrap }
    @media(max-width:1100px) {
        .filters { width:100% }
        .filters label { flex:1 1 100%;min-width:0 }
        .filters select { width:100%;min-width:0 }
        .concert-videos :is(table,tbody,tr) { display:block }
        .concert-videos thead { display:none }
        .concert-videos tr { padding:10px;border-bottom:1px solid var(--line) }
        .concert-videos td { display:flex;justify-content:space-between;gap:12px;border:0;padding:6px }
        .concert-videos td:first-child { display:block }
        .concert-videos td[data-label]::before { content:attr(data-label);color:var(--muted) }
    }
</style>
@endpush
