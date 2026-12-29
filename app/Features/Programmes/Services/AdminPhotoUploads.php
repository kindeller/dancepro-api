<?php

namespace App\Features\Programmes\Services;

use App\Features\Programmes\Models\Programme;
use App\Features\Programmes\Models\ProgrammePhotoContribution;
use App\Features\Programmes\Models\ProgrammePhotoGallery;
use App\Features\Programmes\Models\ProgrammeUploadPlan;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Tracking\Services\CompetitionTrackerMedia;
use Illuminate\Support\Facades\DB;

class AdminPhotoUploads
{
    public function __construct(private readonly PhotoUploadProgress $progress, private readonly ProgrammeUploadRoles $roles, private readonly PhotoContributionScope $scope) {}

    public function forEvent(SchedulingEvent $event, ?string $planUuid, array $filters = []): array
    {
        $programme = Programme::where('scheduling_event_id', $event->id)->first();
        // Sorting hydrated plans avoids a MySQL filesort of their large JSON snapshots.
        $plans = ProgrammeUploadPlan::where('programme_id', $programme?->id)->get()->sortByDesc('id')->values();
        $gallery = ProgrammePhotoGallery::where('scheduling_event_id', $event->id)->first();
        $plan = $planUuid ? $plans->firstWhere('uuid', $planUuid) : ($plans->firstWhere('id', $gallery?->programme_upload_plan_id) ?? $plans->first());
        abort_if($planUuid && ! $plan, 404);
        $progress = $plan ? $this->progress->forEvent($event, $plan->uuid) : null;
        $roster = app(ProgrammePhotographers::class)->forEvent($event);
        $photoRoles = collect($this->roles->forEvent($event)['roles'])->where('media_type', 'photo');
        $uploadSummary = [
            'photographers' => collect($roster['photographers'])->unique('crew_uuid')->count(),
            'roles' => $photoRoles->count(),
            'verified' => collect($progress['photographers'] ?? [])->sum('verified_file_count'),
            'pending' => collect($progress['photographers'] ?? [])->sum('pending_file_count'),
        ];
        $uploadSummary['registered'] = $uploadSummary['verified'] + $uploadSummary['pending'];
        $uploadSummary['percent'] = $uploadSummary['registered'] ? (int) floor(100 * $uploadSummary['verified'] / $uploadSummary['registered']) : null;
        $roleDetails = [];
        $scopeNodes = $plan ? app(CompetitionProgrammeNodes::class)->nodes($plan) : [];
        if ($plan) {
            $nodes = collect(app(CompetitionProgrammeNodes::class)->nodes($plan))->keyBy('uuid');
            $contributions = ProgrammePhotoContribution::with('role')->where('programme_upload_plan_id', $plan->id)->get();
            foreach ($photoRoles as $role) {
                if ($role['media_type'] !== 'photo') {
                    continue;
                }
                $items = array_keys($this->scope->items($plan, $role, $event));
                $own = $contributions->filter(fn ($entry) => $entry->role->uuid === $role['role_uuid'])->keyBy('item_uuid');
                $roleDetails[] = ['role' => $role, 'items' => array_map(fn ($uuid) => [
                    'uuid' => $uuid, 'title' => trim(($nodes[$uuid]['folder_number'] ?? $nodes[$uuid]['number'] ?? '').' '.$nodes[$uuid]['title']),
                    'status' => $own->get($uuid)?->status ?? 'missing', 'reason' => $own->get($uuid)?->waiver_reason,
                ], $items)];
            }
        }
        $history = DB::table('programme_upload_audits as audits')->leftJoin('users', 'users.id', '=', 'audits.actor_user_id')->leftJoin('crew_roles', 'crew_roles.uuid', '=', 'audits.role_uuid')
            ->where('audits.event_uuid', $event->uuid)->whereIn('audits.action', ['contribution_waive', 'contribution_reinstate', 'waiver_reopened'])
            ->select('audits.*', 'users.name as actor_name', 'crew_roles.name as role_name')->orderByDesc('audits.id')->limit(50)->get();

        $nodesById = collect($scopeNodes)->keyBy('uuid');
        $days = $nodesById->where('kind', 'day')->values();
        $sections = $nodesById->where('kind', 'section')->filter(fn ($section) => empty($filters['day']) || ($section['parent_uuid'] ?? null) === $filters['day'])->values();
        if ($filters) {
            $roleDetails = array_map(function ($detail) use ($filters, $nodesById) {
                $detail['items'] = array_values(array_filter($detail['items'], function ($item) use ($filters, $nodesById): bool {
                    $node = $nodesById->get($item['uuid']);
                    $section = $nodesById->get($node['parent_uuid'] ?? '');

                    return (empty($filters['section']) || ($node['parent_uuid'] ?? null) === $filters['section'])
                        && (empty($filters['day']) || ($section['parent_uuid'] ?? null) === $filters['day']);
                }));

                return $detail;
            }, $roleDetails);
        }

        $gapIssues = $event->event_type->value === 'competition' ? app(CompetitionTrackerMedia::class)->forEvent($event, $programme)['issues']->where('tone', 'caution') : collect();

        return compact('gapIssues', 'event', 'plans', 'plan', 'progress', 'roleDetails', 'history', 'scopeNodes', 'roster', 'uploadSummary', 'filters', 'days', 'sections');
    }
}
