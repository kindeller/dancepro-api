@extends('layouts.admin', ['title' => 'Issues & follow-ups', 'heading' => 'Issues & follow-ups', 'subheading' => $event->name])
@section('content')
<p><a href="{{ $returnUrl }}">← Back to event tracker</a> · <a href="{{ route('admin.scheduling-events.show', $event) }}">Event details</a></p>
@include('admin.tracking._follow-up-list', ['workspaceIssues' => $issues])
@endsection
