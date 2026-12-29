@extends('layouts.admin', ['title' => 'Competition follow-ups', 'heading' => 'Competition follow-ups', 'subheading' => $event->name])
@section('content')
@include('admin.tracking._task-bar', ['bar' => $trackerBar])
@include('admin.tracking._follow-up-list', ['workspaceIssues' => app(\App\Features\Tracking\Services\TrackerFollowUps::class)->forEvent($event)])
@include('admin.tracking._return-position')
@endsection
