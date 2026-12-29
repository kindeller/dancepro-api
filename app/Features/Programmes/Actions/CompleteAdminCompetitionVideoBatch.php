<?php

namespace App\Features\Programmes\Actions;

use App\Features\Crew\Models\CrewRole;
use App\Features\Programmes\Models\CompetitionVideoBatch;
use App\Features\Programmes\Models\Programme;
use App\Features\Programmes\Models\ProgrammeUploadPlan;
use App\Features\Programmes\Services\CompetitionProgrammeNodes;
use App\Features\Programmes\Services\CompetitionVideoUploads;
use App\Features\Programmes\Services\UploadAudit;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CompleteAdminCompetitionVideoBatch
{
    public function __construct(private readonly CompetitionVideoUploads $uploads, private readonly CompetitionProgrammeNodes $nodes, private readonly UploadAudit $audit) {}

    public function execute(SchedulingEvent $event, CompetitionVideoBatch $batch, User $actor): void
    {
        DB::transaction(function () use ($event, $batch, $actor): void {
            $event = SchedulingEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();
            abort_unless($event->event_type->value === 'competition' && ! $event->cancelled_at && $batch->scheduling_event_id === $event->id, 404);
            $programme = Programme::where('scheduling_event_id', $event->id)->lockForUpdate()->firstOrFail();
            $batch = CompetitionVideoBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if ($batch->status === 'complete') {
                return;
            }
            $plan = ProgrammeUploadPlan::findOrFail($batch->programme_upload_plan_id);
            abort_unless($plan->programme_id === $programme->id && $plan->programme_revision_id === $programme->latestRevision?->id, 409, 'This batch uses an earlier programme. Reconcile it first.');
            $items = collect($this->nodes->nodes($plan))->filter(fn ($node) => $node['kind'] === 'item' && ($node['item_kind'] ?? null) !== 'break' && empty($node['merged_into_uuid']))->keyBy('uuid');
            abort_unless($batch->files->isNotEmpty() && $batch->files->every(fn ($file) => $file->status === 'verified' && $file->verified_at && filled($file->storage_key) && $items->has($file->item_uuid)), 409, 'Verify every file and match every routine before completing the batch.');
            $this->uploads->complete($event, $batch);
            $this->audit->record($event, CrewRole::findOrFail($batch->crew_role_id)->uuid, $actor, 'competition_video_batch_completed', null, ['batch_uuid' => $batch->uuid, 'source' => 'admin']);
        });
    }
}
