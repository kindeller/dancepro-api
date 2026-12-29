@php($crewTab = in_array(request()->query('crew_tab'), ['schedule', 'assignments', 'acknowledgements'], true) ? request()->query('crew_tab') : 'assignments')
<nav class="contact-tabs" aria-label="Crew workspace" style="overflow-x:auto;margin-bottom:16px">
@foreach(['schedule' => 'Schedule', 'assignments' => 'Assignments', 'acknowledgements' => 'Acknowledgements'] as $value => $label)<a href="{{ request()->fullUrlWithQuery(['crew_tab' => $value]) }}" @if($crewTab === $value) aria-current="page" @endif>{{ $label }}</a>@endforeach
</nav>
@if($crewTab === 'schedule')
<p class="muted">Save times for each event together. Arrival/setup allowances follow the existing scheduling rules.</p>
@foreach($workspaceCrewEvents as $scheduleEvent)
<h2>{{ $scheduleEvent->name }}</h2>
@include('admin.scheduling-events._schedule', ['event' => $scheduleEvent, 'scheduleFormId' => 'event-schedule-times-'.$scheduleEvent->uuid, 'checklistProgress' => [], 'showPrestartProgress' => false])
@endforeach
@elseif($crewTab === 'acknowledgements')
<section class="card card-pad"><h2>Outstanding acknowledgements</h2>
@php($pendingAcknowledgements = $shifts->flatMap->assignments->filter(fn ($assignment) => $assignment->status === 'published' && $assignment->acknowledgement_status !== 'acknowledged')->groupBy('crew_profile_id'))
@forelse($pendingAcknowledgements as $assignments)
<article style="border-top:1px solid var(--line);padding:12px 0"><strong>{{ $assignments->first()->crewProfile->preferred_name ?: $assignments->first()->crewProfile->user->name }}</strong>
@foreach($assignments as $assignment)<p>{{ $assignment->shift->schedulingEvent->name }} · {{ $assignment->shift->shift_date->format('D j M') }} · {{ ucfirst($assignment->shift->period?->value ?? 'concert') }} · {{ $assignment->role->name }}</p>@endforeach
</article>
@empty<p class="muted">No published shifts are waiting for acknowledgement. Pencilled assignments appear under Assignments.</p>@endforelse
</section>
@else
@include('admin.scheduling-events._availability', ['isolated' => true])
@endif
