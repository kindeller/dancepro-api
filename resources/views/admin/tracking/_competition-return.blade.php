@if($trackerEvent?->event_type->value === 'competition')
    @php($competitionBar = app(\App\Features\Tracking\Services\CompetitionTrackerBar::class)->forSourcePage($trackerEvent))
    @if($competitionBar)
        @push('styles')
        <style>@media(max-width:760px){.content .contact-tabs{overflow-x:auto}.content .contact-tabs a{flex:0 0 auto}}</style>
        @endpush
        @include('admin.tracking._task-bar', ['bar' => $competitionBar])
        @include('admin.tracking._return-position')
    @else
        @php($competitionContext = session('competition_tracker_context', ['view' => 'date', 'year' => $trackerEvent->event_date?->year ?? now()->year, 'phase' => 'all']))
        <div class="toolbar" style="margin-bottom:16px"><a class="button secondary" href="{{ route('admin.concert-tracker.index', ['kind' => 'competition'] + $competitionContext) }}">← Back to event tracker</a></div>
    @endif
@endif
