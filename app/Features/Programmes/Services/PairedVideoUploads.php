<?php

namespace App\Features\Programmes\Services;

use App\Features\Programmes\Models\CompetitionVideoBatch;
use App\Features\Programmes\Models\CompetitionVideoFile;
use App\Features\Programmes\Models\ConcertVideoBatch;
use App\Features\Programmes\Models\ConcertVideoFile;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

class PairedVideoUploads
{
    public function __construct(
        private readonly ConcertVideoUploads $concerts,
        private readonly CompetitionVideoUploads $competitions,
        private readonly ProgrammeUploadRoles $roles,
        private readonly PairedVideoStorage $storage,
    ) {}

    public function capability(SchedulingEvent $event, array $input): array
    {
        if ($event->event_type->value === 'competition') {
            $allowed = collect($this->roles->forEvent($event)['roles'])->contains(fn ($role) => $role['role_uuid'] === strtolower($input['role_uuid']) && $role['media_type'] === 'video');
        } else {
            $item = $event->concertBookingItem;
            $allowed = $item?->concert && $item->item_type->value === 'concert' && $item->booking?->wants_concert_videography;
        }
        abort_unless($allowed, 409, 'Check the video booking or videographer role for this event.');

        return ['schema_version' => 1];
    }

    public function begin(SchedulingEvent $event, User $actor, array $input): array
    {
        $files = collect($input['files'])->keyBy(fn ($file) => strtolower($file['file_uuid']))->sortKeys();
        $manifest = hash('sha256', json_encode($files->map(fn ($file) => [
            $file['preparation_uuid'], $file['profile'], ...array_map(fn ($v) => [$v['file_name'], $v['content_type'], (int) $v['byte_count'], $v['sha256']], [$file['original'], $file['mobile']]),
        ]), JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($event, $actor, $input, $files, $manifest) {
            $event = SchedulingEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();
            abort_if($event->cancelled_at, 409);
            $originals = $files->map(fn ($file, $id) => ['file_uuid' => $id, ...$file['original']]);
            if ($event->event_type->value === 'competition') {
                $batch = $this->competitions->begin($event, $actor, $input, $manifest);
                if ($batch->wasRecentlyCreated) {
                    foreach ($originals as $id => $original) {
                        $file = $this->competitions->reserve($event, $batch, $original)['file'];
                        if ($file->competition_video_batch_id !== $batch->id) {
                            abort_unless($file->batch->completed_at && $file->media_asset_id && $file->paired_upload
                                && $file->original_filename === $original['file_name']
                                && $file->paired_upload['mobile']['sha256'] === $files[$id]['mobile']['sha256']
                                && $file->paired_upload['mobile']['byte_count'] === (int) $files[$id]['mobile']['byte_count'],
                                409, 'This original is already reserved. Resume its existing upload or review it in Competition Videos.');

                            continue;
                        }
                        $prefix = $file->item_uuid ? Uuid::uuid5($event->uuid, 'customer-video-routine/'.$file->item_uuid)->toString() : $event->uuid;
                        $this->prepare($file, $files[$id], $prefix);
                    }
                    if (! $batch->files()->exists()) {
                        $batch->update(['status' => 'complete', 'completed_at' => now()]);
                    }
                }
            } else {
                $conflict = ConcertVideoFile::whereIn('uuid', $files->keys())->whereHas('batch', fn ($q) => $q->where('uuid', '!=', strtolower($input['batch_uuid'])))->exists();
                abort_if($conflict, 409, 'This file belongs to a different video queue.');
                $batch = $this->concerts->begin($event, $actor, ['batch_uuid' => $input['batch_uuid'], 'files' => $originals->values()->all()], $manifest);
                if ($batch->wasRecentlyCreated) {
                    foreach ($batch->files as $file) {
                        $this->prepare($file, $files[$file->uuid], PairedVideoReceipt::collectionUuid($batch));
                    }
                }
            }

            $receipt = $this->receipt($batch);
            $receipt['already_uploaded'] = $files->keys()->diff(collect($receipt['files'])->pluck('file_uuid'))->values();

            return $receipt;
        });
    }

    private function prepare(ConcertVideoFile|CompetitionVideoFile $file, array $input, string $prefix): void
    {
        $asset = PairedVideoReceipt::assetUuid($file) ?? (string) Str::uuid();
        $pair = ['asset_uuid' => $asset, 'prefix' => $prefix, 'preparation_uuid' => $input['preparation_uuid'], 'profile' => $input['profile']];
        foreach (['original', 'mobile'] as $kind) {
            $pair[$kind] = [
                ...$input[$kind], 'byte_count' => (int) $input[$kind]['byte_count'], 'uuid' => (string) Str::uuid(),
                'key' => $kind === 'original' ? $file->storage_key : "$prefix/media/$asset/stream/fallback.mp4",
                'verified' => $kind === 'original' && $file->verified_at !== null,
            ];
        }
        $file->update(['paired_upload' => $pair, 'verified_at' => null]);
    }

    private function receipt(ConcertVideoBatch|CompetitionVideoBatch $batch): array
    {
        return ['batch_uuid' => $batch->uuid, 'completed' => $batch->completed_at !== null,
            'files' => $batch->files()->get()->map(fn ($file) => [
                'file_uuid' => $file->uuid, 'asset_uuid' => $file->paired_upload['asset_uuid'],
                'needs_assignment' => $file instanceof CompetitionVideoFile && ! $file->item_uuid,
                'original_uuid' => $file->paired_upload['original']['uuid'], 'mobile_uuid' => $file->paired_upload['mobile']['uuid'],
                'original_verified' => $file->paired_upload['original']['verified'], 'mobile_verified' => $file->paired_upload['mobile']['verified'],
            ])->values()];
    }

    private function batch(SchedulingEvent $event, User $actor, string $uuid): ConcertVideoBatch|CompetitionVideoBatch
    {
        $model = $event->event_type->value === 'competition' ? CompetitionVideoBatch::class : ConcertVideoBatch::class;
        $batch = $model::where('uuid', $uuid)->whereNotNull('paired_manifest')->where('scheduling_event_id', $event->id)
            ->where('created_by_user_id', $actor->id)->firstOrFail();
        if ($batch instanceof ConcertVideoBatch) {
            $this->concerts->assertBatch($event, $batch, $actor);
        }

        return $batch;
    }

    public function transfer(SchedulingEvent $event, User $actor, string $batchUuid, string $fileUuid, string $kind, string $operation, array $input): array
    {
        return DB::transaction(function () use ($event, $actor, $batchUuid, $fileUuid, $kind, $operation, $input) {
            $batch = $this->batch($event, $actor, $batchUuid);
            $file = $batch->files()->where('uuid', $fileUuid)->lockForUpdate()->firstOrFail();
            $pair = $file->paired_upload;
            abort_unless(isset($pair[$kind]['uuid']), 404);
            if (! $pair[$kind]['verified']) {
                abort_if($batch->completed_at, 409);
                $result = $this->storage->transfer($file, $pair[$kind], $kind, $operation, $input);
                PairedVideoReceipt::saveState($file, $pair);
            }

            return ['verified' => $pair[$kind]['verified'], 'pair_verified' => $file->verified_at !== null, ...($result ?? [])];
        });
    }

    public function complete(SchedulingEvent $event, User $actor, string $uuid): array
    {
        $batch = $this->batch($event, $actor, $uuid);
        if ($batch instanceof ConcertVideoBatch) {
            $this->concerts->complete($event, $batch, $actor);
        } else {
            $this->competitions->complete($event, $batch);
        }

        return $this->receipt($batch->refresh());
    }
}
