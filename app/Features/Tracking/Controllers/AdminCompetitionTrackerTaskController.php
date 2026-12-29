<?php

namespace App\Features\Tracking\Controllers;

use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Scheduling\Services\EventAvailability;
use App\Features\Tracking\Actions\SaveCompetitionTrackerTaskFields;
use App\Features\Tracking\Requests\ConcertTrackerRequest;
use App\Features\Tracking\Requests\UpdateCompetitionTrackerBarRequest;
use App\Features\Tracking\Services\CompetitionTracker;
use App\Features\Tracking\Services\CompetitionTrackerBar;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class AdminCompetitionTrackerTaskController extends Controller
{
    public function show(ConcertTrackerRequest $request, SchedulingEvent $schedulingEvent, string $taskKey, CompetitionTracker $tracker, CompetitionTrackerBar $bar, EventAvailability $availability): Response|RedirectResponse
    {
        Gate::authorize('manageScheduling');
        $detail = $tracker->detail($schedulingEvent, $taskKey);
        if (! $detail['sourceReady']) {
            return response()->view('admin.tracking.competition-task-blocked', $detail + [
                'trackerBar' => $bar->page($detail, $request->session()->get('competition_tracker_context', [])),
            ])->header('Cache-Control', 'private, no-store');
        }
        if ($taskKey === 'crew') {
            return response()->view('admin.tracking.competition-crew', $detail + $availability->page([], $schedulingEvent) + [
                'trackerBar' => $bar->page($detail, $request->session()->get('competition_tracker_context', [])),
            ])->header('Cache-Control', 'private, no-store');
        }
        if ($taskKey !== 'follow_ups') {
            return redirect()->to($bar->sourceUrl($schedulingEvent, $taskKey));
        }

        return response()->view('admin.tracking.competition-follow-ups', $detail + [
            'trackerBar' => $bar->page($detail, $request->session()->get('competition_tracker_context', [])),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(UpdateCompetitionTrackerBarRequest $request, SchedulingEvent $schedulingEvent, string $taskKey, CompetitionTracker $tracker, CompetitionTrackerBar $bar, SaveCompetitionTrackerTaskFields $save): JsonResponse|RedirectResponse
    {
        $tracker->detail($schedulingEvent, $taskKey);
        $save->execute($schedulingEvent, $taskKey, $request->user(), $request->safe()->except(['panel']));
        if ($request->expectsJson()) {
            if ($taskKey === 'follow_ups' && $request->validated('panel') === 'follow_up') {
                return response()->json(['success' => true, 'message' => 'Tracker updated.', 'data' => [
                    'redirect' => route('admin.competition-tracker.tasks.show', [$schedulingEvent, $taskKey]),
                ]]);
            }

            return response()->json(['success' => true, 'message' => 'Tracker updated.', 'data' => [
                'html' => view('admin.tracking._task-bar', ['bar' => $bar->page($tracker->detail($schedulingEvent, $taskKey), $request->session()->get('competition_tracker_context', []))])->render(),
            ]]);
        }

        return back()->with('status', 'Tracker updated.');
    }
}
