@php($scheduleFormId = $scheduleFormId ?? 'event-schedule-times')
<section class="card card-pad" style="margin-top:20px">
    <div class="toolbar"><h2>Schedule</h2><button form="{{ $scheduleFormId }}" type="submit">Save all times</button></div>
    <form id="{{ $scheduleFormId }}" method="POST" action="{{ route('admin.scheduling-events.times', $event) }}">
        @csrf
        @method('PATCH')
    </form>
    <p class="muted">Enter times for the shifts you know, then save them together. Leave both fields blank to leave a shift unchanged.</p>
    <div class="grid" style="margin-top:14px">
        @foreach($event->shifts as $shiftIndex => $shift)
            <div class="card card-pad">
                <div class="toolbar">
                    <div>
                        <strong>{{ $shift->shift_date->format('D j M Y') }}@if($shift->period) · {{ ucfirst($shift->period->value) }}@endif</strong>
                        <div class="muted">@if($shift->requires_setup) Setup · @endif @if($shift->requires_set_down) Set-down @endif</div>
                    </div>
                    @if($shift->starts_at)
                        <div><strong>{{ $shift->starts_at->format('g:i a') }}–{{ $shift->estimated_finish_at?->format('g:i a') ?: 'TBC' }}</strong><div class="muted">Posted arrival {{ $shift->posted_arrival_at?->format('g:i a') ?: 'TBC' }}</div></div>
                    @else
                        <span class="badge expired">Times TBC</span>
                    @endif
                </div>
                <div class="filters">
                    <input form="{{ $scheduleFormId }}" type="hidden" name="shifts[{{ $shiftIndex }}][uuid]" value="{{ $shift->uuid }}">
                    <label>Start time
                        <input form="{{ $scheduleFormId }}" type="time" name="shifts[{{ $shiftIndex }}][start_time]" value="{{ old('shifts.'.$shiftIndex.'.start_time', $shift->starts_at?->format('H:i')) }}">
                        @error('shifts.'.$shiftIndex.'.start_time')<span role="alert" style="color:#b42318">{{ $message }}</span>@enderror
                    </label>
                    <label>Finish before set-down
                        <input form="{{ $scheduleFormId }}" type="time" name="shifts[{{ $shiftIndex }}][finish_time]" value="{{ old('shifts.'.$shiftIndex.'.finish_time', $shift->estimated_finish_at?->copy()->subMinutes($shift->requires_set_down?20:0)->format('H:i')) }}">
                        @error('shifts.'.$shiftIndex.'.finish_time')<span role="alert" style="color:#b42318">{{ $message }}</span>@enderror
                    </label>
                </div>
                @if(($showPrestartProgress ?? true) && $shift->assignments->isNotEmpty())
                    <div style="margin-top:12px;border-top:1px solid var(--line);padding-top:10px">
                        <strong>Pre-start progress</strong>
                        @foreach($shift->assignments as $assignment)
                            @php($progress=$checklistProgress[$assignment->id]??['done'=>0,'total'=>0])
                            <div class="toolbar" style="margin-top:5px"><span>{{ $assignment->crewProfile->preferred_name }} · {{ $assignment->role->name }}</span><span class="badge {{ $progress['total']>0&&$progress['done']===$progress['total']?'':'pending' }}">{{ $progress['done'] }} / {{ $progress['total'] }} complete</span></div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>
    <div style="margin-top:16px"><button form="{{ $scheduleFormId }}" type="submit">Save all times</button></div>
</section>
