<?php

namespace App\Features\Tracking\Services;

use App\Features\Programmes\Models\Programme;
use App\Features\Programmes\Models\ProgrammeUploadPlan;
use App\Features\Reporting\Services\EventRevenueReport;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Tracking\Support\CompetitionTrackerStatus as Status;
use App\Features\Tracking\Support\CompetitionTrackerTaskCatalog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class CompetitionTracker
{
    public function __construct(private readonly CompetitionTrackerTaskCatalog $catalog, private readonly CompetitionTrackerMedia $media, private readonly EventRevenueReport $revenue, private readonly CompetitionTrackerMetadata $metadata) {}

    public function page(string $view, int $year, string $phase, bool $attention): array
    {
        $rows = $this->rows($year);
        $finance = $rows->isEmpty() ? collect() : $this->revenue->report(['kind' => 'competition', 'date_from' => $year.'-01-01', 'date_to' => $year.'-12-31'])['rows']->keyBy('uuid');
        $rows = $rows->map(function (array $row) use ($finance): array {
            $figures = $finance->get($row['event']->uuid);
            $money = fn ($cents): string => '$'.number_format($cents / 100, 2);
            $detail = $figures ? 'Sales '.$money($figures['actual']).' · Photos '.$money($figures['photo']).' · Videos '.$money($figures['video']).' · Mixed '.$money($figures['mixed']).' · Refunds '.$money($figures['refunds']).' · Crew '.$money($figures['crew']).' · Expenses '.$money($figures['expenses']).'. GST included. External expenses must still be entered.' : 'Open Event revenue to review sales and recorded costs.';
            $row['tasks']->put('finance', Status::make('in_progress', $figures ? $money($figures['actual']).' sales' : 'Review figures', $detail,
                route('admin.media-revenue.show', ['kind' => 'competition', 'eventUuid' => $row['event']->uuid])) + ['informational' => true]);
            $row['financeNote'] = $figures && ($figures['cost_missing'] || $figures['cost_estimated']) ? 'Crew costs are incomplete or estimated.' : 'Recorded costs only; finance remains open.';

            return $row;
        });
        $rows = $this->metadata->apply($rows);
        $yearSummary = $this->summary($rows);
        request()->attributes->set('competition_tracker_attention_'.$year, $yearSummary['attention']);
        Cache::put('competition-tracker-attention:'.$year, $yearSummary['attention'], now()->addSeconds(30));
        $definitions = $this->catalog->forPhase($phase);
        $rows = $rows->map(function ($row) use ($definitions): array {
            $row['nextActions'] = app(TrackerWorkspace::class)->nextActions($row['tasks']);
            $row['tasks'] = $row['tasks']->only($definitions->pluck('key')->all());

            return $row;
        });
        $summary = $this->summary($rows);
        if ($attention) {
            $rows = $rows->filter(fn ($row) => $row['tasks']->contains(fn ($task) => $task['attention']));
        }
        $rows = $view === 'organiser' ? $rows->sortBy([['organiser', 'asc'], ['event_date', 'asc']])->values() : $rows->values();
        $phases = CompetitionTrackerTaskCatalog::PHASES;
        $kind = 'competition';
        $pendingCount = 0;
        $galleryLogins = collect();
        $releaseLogins = collect();

        return compact('view', 'year', 'phase', 'attention', 'phases', 'definitions', 'rows', 'summary', 'kind', 'pendingCount', 'galleryLogins', 'releaseLogins');
    }

    public function notificationCount(int $year): int
    {
        return request()->attributes->get('competition_tracker_attention_'.$year)
            ?? Cache::remember('competition-tracker-attention:'.$year, now()->addSeconds(30), fn () => $this->summary($this->metadata->apply($this->rows($year)))['attention']);
    }

    public function detail(SchedulingEvent $event, string $key): array
    {
        abort_unless($event->event_type->value === 'competition' && ! $event->cancelled_at, 404);
        $definition = $this->catalog->forPhase('all')->firstWhere('key', $key);
        abort_unless($definition, 404);
        $rows = $this->rows($event->event_date?->year ?? now()->year, $event->id);
        $row = $rows->first();
        abort_unless($row, 404);
        $row['tasks']->put('finance', Status::make('in_progress', 'Review figures',
            'Review GST-inclusive sales, recorded crew costs and external expenses in Event revenue. Finance remains informational and is not automatically marked complete.',
            route('admin.media-revenue.show', ['kind' => 'competition', 'eventUuid' => $event->uuid])) + ['informational' => true]);
        $row = $this->metadata->apply(collect([$row]))->first();
        if ($key === 'programme' && $row['tasks'][$key]['key'] === 'complete') {
            $status = $row['tasks'][$key];
            $status['completedAt'] = Programme::where('scheduling_event_id', $event->id)->first()?->latestRevision?->confirmed_at;
            $row['tasks']->put($key, $status);
        }

        return $row + ['definition' => $definition, 'status' => $row['tasks'][$key],
            'sourceReady' => $key !== 'videos' || $this->videoSourceReady($event)];
    }

    private function videoSourceReady(SchedulingEvent $event): bool
    {
        $planId = ProgrammeUploadPlan::whereIn('programme_id', Programme::where('scheduling_event_id', $event->id)->select('id'))->max('id');
        $plan = $planId ? ProgrammeUploadPlan::find($planId) : null;

        return ($plan?->snapshot['event_type'] ?? null) === 'competition' && ! empty($plan->snapshot['nodes']);
    }

    private function rows(int $year, ?int $eventId = null): Collection
    {
        $events = SchedulingEvent::with(['venue', 'competitionContact', 'roleRequirements.crewRole', 'shifts.roleRequirements.crewRole', 'shifts.assignments.role', 'shifts.assignments.crewProfile.user'])
            ->where('event_type', 'competition')->whereNull('cancelled_at')
            ->when($eventId, fn ($query) => $query->whereKey($eventId), fn ($query) => $query->whereYear('event_date', $year))
            ->orderBy('event_date')->orderBy('name')->get();
        $programmes = Programme::with('latestRevision')->whereIn('scheduling_event_id', $events->modelKeys())->get()->keyBy('scheduling_event_id');

        return $events->map(function (SchedulingEvent $event) use ($programmes): array {
            $programme = $programmes->get($event->id);
            $date = $event->shifts->pluck('shift_date')->filter()->sort()->first() ?? $event->event_date;
            $eventUrl = route('admin.scheduling-events.show', $event);
            $hasRoles = $event->roleRequirements->contains(fn ($role) => $role->quantity > 0)
                || $event->shifts->contains(fn ($shift) => $shift->roleRequirements->contains(fn ($role) => $role->quantity > 0));
            $detailsReady = $event->venue !== null && filled($event->eventCode()) && $event->shifts->isNotEmpty() && $hasRoles;
            $missingDetails = collect(['venue' => $event->venue === null, 'organiser/code' => blank($event->eventCode()), 'competition days' => $event->shifts->isEmpty(), 'required media roles' => ! $hasRoles])->filter()->keys()->join(', ');
            $tasks = collect(['event_details' => Status::make($detailsReady ? 'complete' : 'waiting', $detailsReady ? 'Complete' : 'Needs setup',
                $detailsReady ? 'Venue, organiser/code, competition days and media roles are recorded.' : 'Add '.$missingDetails.'. Open event details to finish setup.', $eventUrl, ! $detailsReady, $date)]);
            $confirmed = $programme?->latestRevision?->confirmed_at !== null && $programme->latestRevision->version === $programme->draft_version;
            $tasks->put('programme', Status::make($confirmed ? 'complete' : 'waiting', $confirmed ? 'Confirmed' : ($programme?->latestRevision ? 'Changes to confirm' : ($programme ? 'In preparation' : ($event->programme_path ? 'Received' : 'Not received'))),
                $confirmed ? 'Current programme confirmed; routine identities and numbering are retained.' : 'Receive, prepare and confirm the current programme before capture. New drafts do not replace confirmed upload plans.',
                route('admin.programmes.show', $event), false, $date));
            $tasks->put('crew', $this->crew($event, $date));
            $media = $this->media->forEvent($event, $programme);
            $tasks->put('photos', $media['photos']);
            $tasks->put('videos', $media['videos']);
            $tasks->put('follow_ups', Status::make($media['issues']->isEmpty() ? 'complete' : 'failed', $media['issues']->isEmpty() ? 'None recorded' : $media['issues']->count().' to resolve',
                $media['issues']->isEmpty() ? 'No recorded media exceptions. Ordinary outstanding uploads remain in Photos and Videos.' : $media['issues']->pluck('label')->join(' · '),
                $media['issues']->first()['url'] ?? route('admin.competition-gallery.show', $event), $media['issues']->isNotEmpty()));

            $tasks->put('media_ready_email', app(CompetitionMediaCommunications::class)->status($event));

            return ['event' => $event, 'event_date' => $date, 'name' => $event->name, 'organiser' => $event->competitionContact?->name ?? $event->organiser_name ?? 'Organiser not set',
                'pending' => false, 'tasks' => $tasks, 'days' => $media['days'], 'issues' => $media['issues'],
                'processComplete' => $tasks->every(fn ($task) => in_array($task['key'], ['complete', 'not_required'], true))];
        });
    }

    private function crew(SchedulingEvent $event, $date): array
    {
        $missing = $unpublished = $unacknowledged = $times = 0;
        $waitingCrew = [];
        foreach ($event->shifts as $shift) {
            $requirements = $event->roleRequirements->keyBy('crew_role_id')->replace($shift->roleRequirements->keyBy('crew_role_id'));
            if ($requirements->where('quantity', '>', 0)->isEmpty()) {
                $missing++;
            }
            foreach ($requirements as $requirement) {
                $assignments = $shift->assignments->where('crew_role_id', $requirement->crew_role_id);
                $missing += max(0, $requirement->quantity - $assignments->count());
            }
            $unpublished += $shift->assignments->where('status', '!=', 'published')->count();
            $pending = $shift->assignments->where('status', 'published')->where('acknowledgement_status', '!=', 'acknowledged');
            $unacknowledged += $pending->count();
            foreach ($pending as $assignment) {
                $profile = $assignment->crewProfile;
                $waitingCrew[$profile->id]['name'] = $profile->preferred_name ?: $profile->user->name;
                $waitingCrew[$profile->id]['shifts'][] = $shift->shift_date->format('D j M').' · '.ucfirst($shift->period->value).' · '.$assignment->role->name;
            }
            $times += ! $shift->starts_at || ! $shift->posted_arrival_at || ! $shift->estimated_finish_at ? 1 : 0;
        }
        $ready = $event->shifts->isNotEmpty() && $missing + $unpublished + $unacknowledged + $times === 0;

        return Status::make($ready ? 'complete' : 'waiting', $ready ? 'READY' : ($missing ? $missing.' unfilled' : ($times ? 'Times TBC' : ($unpublished ? 'Pencilled' : 'Awaiting acknowledgement'))),
            $missing.' unfilled positions · '.$times.' shifts need times · '.$unpublished.' unpublished assignments · '.$unacknowledged.' awaiting acknowledgement. Role quantities and shift-specific requirements are respected.',
            route('admin.scheduling-events.show', [$event]), false, $date) + ['waitingCrew' => array_values($waitingCrew),
                'completedAt' => $ready ? $event->shifts->flatMap->assignments->pluck('acknowledged_at')->filter()->max() : null];
    }

    private function summary(Collection $rows): array
    {
        $tasks = $rows->flatMap(fn ($row) => $row['tasks']->reject(fn ($task) => $task['informational'] ?? false));

        return ['attention' => $tasks->where('attention', true)->count(),
            'near_due' => $tasks->filter(fn ($task) => $task['dueDate'] && ! $task['overdue'] && $task['dueDate']->lte(today()->addDays(3)))->count(),
            'open' => $tasks->filter(fn ($task) => ! in_array($task['key'], ['complete', 'not_required'], true))->count(),
            'complete' => $tasks->where('key', 'complete')->count()];
    }
}
