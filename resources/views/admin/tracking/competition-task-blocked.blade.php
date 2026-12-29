@extends('layouts.admin', ['title' => $definition['numbered_label'], 'heading' => $definition['numbered_label'], 'subheading' => $event->name])
@section('content')
@include('admin.tracking._task-bar', ['bar' => $trackerBar])
<section class="card card-pad">
    @if($status['key'] === 'not_required')
    <h2>Competition videos are not required</h2>
    <p>{{ $status['detail'] }}</p>
    <p class="muted">Review the event's days and roles if the booked services change.</p>
    <a class="button secondary" href="{{ route('admin.competition-tracker.tasks.show', [$event, 'event_details']) }}">Open event details</a>
    @else
    <h2>Prepare the programme first</h2>
    <p>Confirm the competition programme and prepare it in the uploader before matching uploaded videos to routines. You can still assign this task, set a deadline or record a follow-up above.</p>
    <a class="button" href="{{ route('admin.competition-tracker.tasks.show', [$event, 'programme']) }}">Open programme preparation</a>
    @endif
</section>
@include('admin.tracking._return-position')
@endsection
