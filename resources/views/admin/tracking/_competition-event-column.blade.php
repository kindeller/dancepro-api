<a @class(['tracker-event-heading', 'tracker-complete-heading' => $row['processComplete']]) href="{{ route('admin.scheduling-events.show', $row['event']) }}"><strong>{{ $row['name'] }}</strong></a>
<small>{{ $row['event']->displayDateRange() }}</small>
<small>{{ $row['event']->venue?->name ?? 'Venue TBC' }}</small>
<small>{{ $row['organiser'] }} · {{ $row['event']->eventCode() ?? 'Code TBC' }}</small>
@if($row['processComplete'])<span class="badge success" title="Operational tasks are complete. Finance remains a live summary.">Operational work complete</span>@endif
@if($row['days']->isNotEmpty())
    <small style="margin-top:8px"><a href="{{ route('admin.photo-uploads.show', $row['event']) }}" title="See required photographer uploads, filtered by day or section">Photo progress by day &amp; section →</a></small>
@endif

@include('admin.tracking._next-actions')
