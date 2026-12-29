<?php

namespace App\Features\Tracking\Controllers;

use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Tracking\Requests\ConcertTrackerRequest;
use App\Features\Tracking\Services\TrackerWorkspace;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class AdminTrackerStatusController extends Controller
{
    public function __invoke(ConcertTrackerRequest $request, SchedulingEvent $schedulingEvent, string $taskKey, TrackerWorkspace $workspace): JsonResponse
    {
        Gate::authorize('manageScheduling');
        $kind = $schedulingEvent->event_type->value;
        $bar = $workspace->statusBar($schedulingEvent, $taskKey, $request->session()->get($kind.'_tracker_context', []));

        return response()->json(['success' => true, 'message' => 'Status refreshed.', 'data' => ['html' => view('admin.tracking._task-bar', compact('bar'))->render()]])->header('Cache-Control', 'private, no-store');
    }
}
