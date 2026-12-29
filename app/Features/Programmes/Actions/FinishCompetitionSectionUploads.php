<?php

namespace App\Features\Programmes\Actions;

use App\Features\Programmes\Models\Programme;
use App\Features\Programmes\Models\ProgrammePhotoContribution;
use App\Features\Programmes\Models\ProgrammePhotoFile;
use App\Features\Programmes\Models\ProgrammePhotoGallery;
use App\Features\Programmes\Models\ProgrammeUploadPlan;
use App\Features\Programmes\Services\CompetitionProgrammeNodes;
use App\Features\Programmes\Services\UploadAudit;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class FinishCompetitionSectionUploads
{
    public function __construct(private readonly RegisterPhotoContributions $register, private readonly CompetitionProgrammeNodes $nodes) {}

    public function execute(SchedulingEvent $event, User $user, array $input): array
    {
        return DB::transaction(function () use ($event, $user, $input): array {
            $event = SchedulingEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();
            abort_unless($event->event_type->value === 'competition', 422, 'Section completion is only available for competitions.');
            $programme = Programme::where('scheduling_event_id', $event->id)->lockForUpdate()->firstOrFail();
            $plan = ProgrammeUploadPlan::where('programme_id', $programme->id)->where('uuid', $input['plan_uuid'])->firstOrFail();
            $nodes = collect($this->nodes->nodes($plan));
            $section = $nodes->first(fn ($node) => $node['uuid'] === strtolower($input['section_uuid']) && $node['kind'] === 'section');
            abort_unless($section, 422, 'Choose a section in this programme.');
            $items = $nodes->where('kind', 'item')->where('parent_uuid', $section['uuid'])
                ->filter(fn ($node) => ($node['item_kind'] ?? 'dance') !== 'break' && empty($node['merged_into_uuid']))->pluck('uuid')->all();
            abort_if($items === [], 422, 'This section has no active routines.');
            $registered = $this->register->execute($event, $user, $input + ['item_uuids' => $items]);
            $contributions = ProgrammePhotoContribution::whereIn('uuid', array_column($registered['contributions'], 'uuid'))->get();
            $gallery = ProgrammePhotoGallery::where('scheduling_event_id', $event->id)->first();
            abort_unless($gallery && $gallery->programme_upload_plan_id === $plan->id, 409, 'This section has no matching photo gallery.');
            $files = ProgrammePhotoFile::whereIn('programme_photo_contribution_id', $contributions->modelKeys())->get();
            $expected = collect($input['file_uuids'])->map(fn ($uuid) => strtolower($uuid))->unique();
            abort_unless($files->whereIn('uuid', $expected)->count() === $expected->count(), 422, 'The upload batch contains photos from another section or role.');
            // Check the complete reserved set, including other Macs and earlier retries.
            abort_if($files->contains(fn ($file) => $file->status !== 'verified' || $file->verified_at === null
                || $file->storage_key === null || $file->storage_disk === null || $file->programme_photo_gallery_id !== $gallery->id),
                409, 'Some section photos have not been verified. Resume uploading this section before completing it.');
            $now = now();
            $changed = false;
            foreach ($contributions as $contribution) {
                if (! in_array($contribution->status, ['complete', 'waived'], true)) {
                    $contribution->update(['status' => 'complete', 'completed_at' => $now, 'completed_by_user_id' => $user->id]);
                    $changed = true;
                }
            }
            if ($changed) {
                app(UploadAudit::class)->record($event, $input['role_uuid'], $user, 'section_completed', null,
                    ['plan_uuid' => $plan->uuid, 'section_uuid' => $section['uuid'], 'batch_file_count' => $expected->count(),
                        'verified_file_count' => $files->whereNull('duplicate_of_file_id')->count(), 'contribution_count' => $contributions->count()]);
            }

            return ['event_uuid' => $event->uuid, 'plan_uuid' => $plan->uuid, 'role_uuid' => $input['role_uuid'],
                'section_uuid' => $section['uuid'], 'status' => 'complete', 'visibility' => 'private',
                'contribution_count' => $contributions->count(), 'verified_file_count' => $files->whereNull('duplicate_of_file_id')->count(),
                'waived_item_count' => $contributions->where('status', 'waived')->count(),
                'completed_at' => ($contributions->max('completed_at') ?? $contributions->max('waived_at'))->toIso8601String()];
        });
    }
}
