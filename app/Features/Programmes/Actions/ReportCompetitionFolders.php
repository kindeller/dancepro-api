<?php

namespace App\Features\Programmes\Actions;

use App\Features\Crew\Models\CrewRole;
use App\Features\Programmes\Models\CompetitionFolderInventory;
use App\Features\Programmes\Models\CompetitionProgrammeTitle;
use App\Features\Programmes\Models\Programme;
use App\Features\Programmes\Services\CompetitionFolderProgress;
use App\Features\Programmes\Services\CompetitionProgrammeNodes;
use App\Features\Programmes\Services\CompetitionProgrammeTitles;
use App\Features\Programmes\Services\NotifySharedProgramme;
use App\Features\Programmes\Services\ProgrammeUploadRoles;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReportCompetitionFolders
{
    public function __construct(private readonly SyncProgramme $sync, private readonly CompetitionProgrammeNodes $nodes,
        private readonly ProgrammeUploadRoles $roles, private readonly CompetitionFolderProgress $progress, private readonly NotifySharedProgramme $notify) {}

    public function execute(SchedulingEvent $event, User $actor, array $input): array
    {
        return DB::transaction(function () use ($event, $actor, $input): array {
            $event = SchedulingEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();
            abort_unless($event->event_type->value === 'competition', 422, 'Choose a competition.');
            $role = collect($this->roles->forEvent($event)['roles'])->firstWhere('role_uuid', strtolower($input['role_uuid']));
            abort_unless($role, 422, 'Choose a configured P1/P2/V event role.');
            $plan = $this->sync->execute($event, $actor, $input['revision_uuid'], $input['nodes'], null, false);
            $nodes = collect($this->nodes->nodes($plan))->keyBy('uuid');
            $folders = [];
            $sharedBaselines = [];
            foreach ($input['folders'] as $folder) {
                $id = strtolower($folder['node_uuid']);
                $node = $nodes->get($id);
                abort_unless($node && in_array($node['kind'], ['section', 'item'], true), 422, 'Choose a known competition folder.');
                $folders[] = ['node_uuid' => $id, 'title' => trim($folder['title'])];
                $sharedBaselines[$id] = $folder['shared_title'] ?? null;
            }
            $roleId = CrewRole::where('uuid', $role['role_uuid'])->value('id');
            $inventory = CompetitionFolderInventory::firstOrNew(['programme_upload_plan_id' => $plan->id,
                'crew_role_id' => $roleId, 'device_uuid' => strtolower($input['device_uuid'])]);
            $before = collect($inventory->folders ?? [])->keyBy('node_uuid');
            $programme = Programme::findOrFail($plan->programme_id);
            $sharedTitles = CompetitionProgrammeTitle::where('programme_id', $programme->id)->get()->keyBy('node_uuid');
            $baseIds = array_column($plan->snapshot['nodes'], 'uuid');
            $changes = [];
            foreach ($folders as $folder) {
                $old = $before->get($folder['node_uuid']);
                $node = $nodes[$folder['node_uuid']];
                $different = $this->progress->title($node['title']) !== $this->progress->title($folder['title']);
                $locallyChanged = $old && $this->progress->title($old['title']) !== $this->progress->title($folder['title']);
                $baseline = $sharedBaselines[$node['uuid']];
                $followingSharedName = $baseline !== null && $this->progress->title($baseline) === $this->progress->title($folder['title']);
                // First reports from a stale/offline station cannot undo an existing correction.
                if ($different && ! $followingSharedName && ($locallyChanged || ! $sharedTitles->has($node['uuid']))) {
                    app(CompetitionProgrammeTitles::class)->accept($programme, $actor, $node, $folder['title']);
                }
                if (! $followingSharedName && (($locallyChanged && $different)
                    || (! $old && (! in_array($node['uuid'], $baseIds, true) || $different)))) {
                    $changes[] = ucfirst($node['kind']).' '.$node['number'].': '.$folder['title'];
                }
            }
            foreach ($before as $id => $folder) {
                if (! in_array($id, array_column($folders, 'node_uuid'), true)) {
                    $changes[] = 'No longer seen on this station: '.$folder['title'];
                }
            }
            $inventory->fill(['folders' => $folders, 'updated_by_user_id' => $actor->id, 'updated_at' => now()])->save();
            if ($changes !== []) {
                $this->notify->competition($event, $actor, $role['role_name'].' folder changes', $changes);
            }

            return $this->progress->forEvent($event, $input['revision_uuid']);
        });
    }
}
