<?php

namespace App\Features\Programmes\Controllers;

use App\Features\Programmes\Actions\CompleteAdminCompetitionVideoBatch;
use App\Features\Programmes\Models\CompetitionVideoBatch;
use App\Features\Programmes\Models\CompetitionVideoFile;
use App\Features\Programmes\Requests\AdminCompetitionVideoRequest;
use App\Features\Programmes\Requests\AssignCompetitionVideoRequest;
use App\Features\Programmes\Requests\CompleteAdminCompetitionVideoRequest;
use App\Features\Programmes\Requests\UpdateCompetitionVideoHoldRequest;
use App\Features\Programmes\Services\CompetitionVideoHolds;
use App\Features\Programmes\Services\CompetitionVideoUploads;
use App\Features\Programmes\Services\CompetitionVideoWorkspace;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

class AdminCompetitionVideoController extends Controller
{
    public function events(AdminCompetitionVideoRequest $request): RedirectResponse
    {
        return to_route('admin.competition.objects.index');
    }

    public function index(AdminCompetitionVideoRequest $request, SchedulingEvent $schedulingEvent, CompetitionVideoWorkspace $workspace): Response
    {
        return response()->view('admin.programmes.competition-videos', $workspace->page($schedulingEvent, $request->validated()) + ['schedulingEvent' => $schedulingEvent])
            ->header('Cache-Control', 'private, no-store');
    }

    public function complete(CompleteAdminCompetitionVideoRequest $request, SchedulingEvent $schedulingEvent, CompetitionVideoBatch $batch, CompleteAdminCompetitionVideoBatch $complete): RedirectResponse
    {
        $complete->execute($schedulingEvent, $batch, $request->user());

        return back()->with('status', 'Batch completed. Verified routines are available to customers unless on HOLD.');
    }

    public function assign(AssignCompetitionVideoRequest $request, SchedulingEvent $schedulingEvent, CompetitionVideoFile $file, CompetitionVideoUploads $uploads): RedirectResponse
    {
        $uploads->assign($schedulingEvent, $file, $request->validated('item_uuid'));

        return back()->with('status', 'Video assigned. Complete its batch here when every file is verified.');
    }

    public function hold(UpdateCompetitionVideoHoldRequest $request, SchedulingEvent $schedulingEvent, CompetitionVideoHolds $holds): RedirectResponse
    {
        $holds->set($schedulingEvent, $request->user(), $request->validated('item_uuid'), $request->boolean('is_held'));

        return back()->with('status', $request->boolean('is_held') ? 'Routine video placed on HOLD.' : 'Routine video unheld.');
    }
}
