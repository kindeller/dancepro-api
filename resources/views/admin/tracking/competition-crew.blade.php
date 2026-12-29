@extends('layouts.admin', ['title' => $definition['numbered_label'], 'heading' => $definition['numbered_label'], 'subheading' => $event->name])
@section('content')
@include('admin.tracking._task-bar', ['bar' => $trackerBar])
<section class="card card-pad" style="min-width:0">
    <h2>{{ $event->name }} · Event availability</h2>
    <p class="muted">Assign the required crew, record shift times, then publish the roster. Crew ready updates when every required assignment is acknowledged.</p>
    @if($status['waitingCrew'] ?? [])
        <details style="margin-bottom:14px"><summary>Waiting for {{ collect($status['waitingCrew'])->pluck('name')->join(', ') }}</summary>
            @foreach($status['waitingCrew'] as $person)<p><strong>{{ $person['name'] }}</strong><br>{{ implode(' · ', $person['shifts']) }}</p>@endforeach
        </details>
    @endif
    @include('admin.tracking._crew-workspace', ['workspaceCrewEvents' => $shifts->pluck('schedulingEvent')->unique('id')])
</section>
@include('admin.tracking._return-position')
@endsection
