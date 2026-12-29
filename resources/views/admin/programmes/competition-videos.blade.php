@extends('layouts.admin', ['title' => 'Competition videos', 'heading' => 'Competition videos', 'subheading' => $schedulingEvent->name])
@section('content')
@include('admin.tracking._competition-return', ['trackerEvent' => $schedulingEvent])
<div class="toolbar" style="margin-bottom:16px"><a href="{{ route('admin.competition.objects.index', ['prefix' => $schedulingEvent->event_date?->format('Y').'/'.$schedulingEvent->eventCode()]) }}">Competition media</a><a href="{{ route('admin.competition-gallery.show', ['schedulingEvent' => $schedulingEvent, 'folder' => request()->query('section') ?: request()->query('day')]) }}">Competition photos</a></div>
@if(session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p class="notice" role="alert">{{ $errors->first() }}</p>@endif
<form method="GET" class="card card-pad" style="margin-bottom:16px">
<div class="filters">
<label>Day<select name="day" onchange="this.form.elements.section.value=''"><option value="">All days</option>@foreach($days as $day)<option value="{{ $day['uuid'] }}" @selected(($filters['day'] ?? '') === $day['uuid'])>{{ filled($day['date'] ?? null) ? \Carbon\Carbon::parse($day['date'])->format('D j M') : $day['title'] }}</option>@endforeach</select></label>
<label>Section<select name="section"><option value="">All sections</option>@foreach($sections as $section)<option value="{{ $section['uuid'] }}" @selected(($filters['section'] ?? '') === $section['uuid'])>{{ $section['number'] }} {{ $section['title'] }}</option>@endforeach</select></label>
<label>Show<select name="state">@foreach(['all' => 'All', 'attention' => 'Needs attention', 'available' => 'Available', 'held' => 'On hold'] as $value => $label)<option value="{{ $value }}" @selected(($filters['state'] ?? 'all') === $value)>{{ $label }}</option>@endforeach</select></label>
<button class="secondary">Apply filters</button><a href="{{ route('admin.competition-videos.index', $schedulingEvent) }}">Clear</a>
</div>
</form>
<section class="card card-pad"><h2>Upload batches</h2>
<p class="muted">Complete a batch after every file is verified and matched. Its routines become available to customers unless on HOLD.</p>
@forelse($batches as $batch)
<details id="batch-{{ $batch->uuid }}" @if($batch->status !== 'complete') open @endif style="padding:14px 0;border-top:1px solid var(--line)">
<summary style="cursor:pointer;font-weight:700">{{ $batch->created_at->format('j M Y g:i a') }} · {{ ucfirst($batch->status) }} · {{ $batch->files->count() }} files</summary>
@foreach($batch->files as $file)
<div style="padding:10px 0;overflow-wrap:anywhere"><strong>{{ $file->original_filename }}</strong> · {{ ucfirst($file->status) }}
@if($file->item_uuid)<span class="muted"> · {{ $allItems->firstWhere('uuid', $file->item_uuid)['title'] ?? 'Routine unavailable' }}</span>
@elseif($batch->status === 'open')
<form method="POST" action="{{ route('admin.competition-videos.assign', [$schedulingEvent, $file]) }}" class="filters">@csrf
<label>Match routine<select name="item_uuid" required><option value="">Choose routine</option>@foreach($allItems as $item)@php($section = $nodes->get($item['parent_uuid']))<option value="{{ $item['uuid'] }}">{{ $section['number'] ?? '' }} {{ $section['title'] ?? '' }} · {{ $item['number'] ?? '' }} {{ $item['title'] }}</option>@endforeach</select></label><button class="secondary">Assign</button>
</form>
@endif
</div>
@endforeach
@if($batchReadiness[$batch->id]['ready'])
<form method="POST" action="{{ route('admin.competition-videos.complete', [$schedulingEvent, $batch]) }}">@csrf<button>Complete verified batch</button></form>
@elseif($batch->status !== 'complete')<p class="muted">{{ $batchReadiness[$batch->id]['reason'] }}</p>@endif
</details>
@empty<p class="muted">No competition videos uploaded yet.</p>@endforelse
</section>
<section class="card card-pad" style="margin-top:16px"><h2>Routine video status</h2>
@forelse($items as $item)
@php($collection = $collections->get($item['uuid']))
@php($held = in_array($item['uuid'], $holds, true))
@php($section = $nodes->get($item['parent_uuid']))
<div id="routine-{{ $item['uuid'] }}" class="toolbar" style="border-top:1px solid var(--line);padding:12px 0">
<div style="flex:1;min-width:0"><small>{{ $section['number'] ?? '' }} {{ $section['title'] ?? '' }}</small><br><strong>{{ $item['number'] ?? '' }} {{ $item['title'] }}</strong><div class="muted">{{ $held ? 'On hold' : ($routineStates[$item['uuid']] === 'available' ? $collection->assets_count.' verified '.Str::plural('clip', $collection->assets_count).' · available to customers' : 'Pending video') }}</div></div>
<form method="POST" action="{{ route('admin.competition-videos.hold', $schedulingEvent) }}">@csrf<input type="hidden" name="item_uuid" value="{{ $item['uuid'] }}"><input type="hidden" name="is_held" value="{{ $held ? 0 : 1 }}"><button class="secondary">{{ $held ? 'Unhold' : 'Hold video' }}</button></form>
</div>
@empty<p class="muted">No routines match these filters.</p>@endforelse
</section>
<details class="card card-pad" style="margin-top:16px"><summary style="cursor:pointer;font-weight:700">HOLD history</summary>@forelse($history as $change)<p>{{ $change->created_at }} · {{ $allItems->firstWhere('uuid', $change->item_uuid)['title'] ?? $change->item_uuid }} · {{ $change->is_held ? 'HOLD' : 'Unhold' }}</p>@empty<p class="muted">No HOLD changes.</p>@endforelse</details>
@endsection
