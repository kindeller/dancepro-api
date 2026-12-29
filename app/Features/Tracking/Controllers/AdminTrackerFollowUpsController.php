<?php

namespace App\Features\Tracking\Controllers;

use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Tracking\Actions\ResolveTrackerFollowUp;
use App\Features\Tracking\Requests\ConcertTrackerRequest;
use App\Features\Tracking\Requests\ResolveTrackerFollowUpRequest;
use App\Features\Tracking\Services\TrackerFollowUps;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class AdminTrackerFollowUpsController extends Controller
{
    public function __invoke(ConcertTrackerRequest $request, SchedulingEvent $schedulingEvent, TrackerFollowUps $followUps): Response
    {
        Gate::authorize('manageScheduling');
        $kind = $schedulingEvent->event_type->value;
        abort_unless(in_array($kind, ['competition', 'concert'], true), 404);

        return response()->view('admin.tracking.event-follow-ups', ['event' => $schedulingEvent, 'issues' => $followUps->forEvent($schedulingEvent),
            'returnUrl' => route('admin.concert-tracker.index', ['kind' => $kind] + $request->session()->get($kind.'_tracker_context', ['year' => $schedulingEvent->event_date?->year, 'phase' => 'all']))])->header('Cache-Control', 'private, no-store');
    }

    public function resolve(ResolveTrackerFollowUpRequest $request, SchedulingEvent $schedulingEvent, string $taskKey, ResolveTrackerFollowUp $resolve): RedirectResponse
    {
        $resolve->execute($schedulingEvent, $taskKey, $request->user());

        return back()->with('status', 'Follow-up resolved. Source readiness remains unchanged.');
    }
}
