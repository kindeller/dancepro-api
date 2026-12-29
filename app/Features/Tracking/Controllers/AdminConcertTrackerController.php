<?php

namespace App\Features\Tracking\Controllers;

use App\Features\Tracking\Requests\ConcertTrackerRequest;
use App\Features\Tracking\Services\CompetitionTracker;
use App\Features\Tracking\Services\ConcertTracker;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

class AdminConcertTrackerController extends Controller
{
    public function __invoke(ConcertTrackerRequest $request, ConcertTracker $tracker, CompetitionTracker $competitions): Response|RedirectResponse
    {
        $input = $request->validated();
        if ($request->routeIs('admin.concert-tracker.legacy')) {
            return redirect()->route('admin.concert-tracker.index', $input);
        }
        $kind = $input['kind'] ?? 'concert';
        $view = $input['view'] ?? 'date';
        $view = $kind === 'competition' && $view === 'studio' ? 'organiser' : ($kind === 'concert' && $view === 'organiser' ? 'date' : $view);
        $year = (int) ($input['year'] ?? now()->year);
        $phase = $input['phase'] ?? 'all';
        $attention = $request->boolean('attention');
        $request->session()->put($kind.'_tracker_context', compact('view', 'year', 'phase', 'attention'));

        $data = $kind === 'competition' ? $competitions->page($view, $year, $phase, $attention) : $tracker->page($view, $year, $phase, $attention);

        return response()->view('admin.tracking.concert-tracker', $data + ['kind' => $kind])
            ->header('Cache-Control', 'private, no-store');
    }
}
