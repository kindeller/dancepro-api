<?php

namespace App\Features\Tracking\Controllers;

use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Tracking\Requests\SendCompetitionMediaRequest;
use App\Features\Tracking\Services\CompetitionMediaCommunications;
use App\Features\Tracking\Services\CompetitionTrackerBar;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class CompetitionMediaCommunicationsController extends Controller
{
    public function show(SchedulingEvent $schedulingEvent, CompetitionMediaCommunications $communications, CompetitionTrackerBar $bar): Response
    {
        Gate::authorize('manageScheduling');

        return response()->view('admin.tracking.competition-media-messages', $communications->page($schedulingEvent) + [
            'trackerBar' => $bar->forSourcePage($schedulingEvent), 'digest' => $communications->digest($schedulingEvent),
            'previews' => collect(['guest', 'account', 'organiser'])->mapWithKeys(fn ($audience) => [$audience => $communications->content($schedulingEvent, $audience)])])->header('Cache-Control', 'private, no-store');
    }

    public function send(SendCompetitionMediaRequest $request, SchedulingEvent $schedulingEvent, CompetitionMediaCommunications $communications): RedirectResponse
    {
        $count = $communications->send($schedulingEvent, $request->user(), $request->validated('spiel'), $request->validated('digest'));

        return back()->with('status', $count.' media-ready messages queued. Delivery status updates after processing.');
    }
}
