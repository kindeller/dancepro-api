<?php

namespace App\Features\Tracking\Services;

use App\Features\Programmes\Models\ConcertVideoBatch;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Tracking\Models\ConcertTrackerTask;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ConcertVideoReadiness
{
    public function page(SchedulingEvent $event): array
    {
        $batch = ConcertVideoBatch::with(['files.asset', 'completedBy'])->where('scheduling_event_id', $event->id)->latest('id')->first();
        $files = $batch?->files ?? collect();
        $studioFiles = $event->studioFiles()->where('kind', 'studio_video')->where('is_current', true)->get();
        $tasks = ConcertTrackerTask::where('scope_type', 'event')->where('scope_id', $event->id)->whereIn('task_key', ['concert_edited', 'quality_check'])->get()->keyBy('task_key');
        $editing = $tasks->get('concert_edited');
        $quality = app(ConcertQualityChecklist::class)->summary($tasks->get('quality_check'));
        $verified = $files->whereNotNull('verified_at')->count();
        $inclusions = $batch?->studio_inclusions ?? [];
        $studioDelivery = app(ConcertStudioDelivery::class)->files($batch);
        $deliveryFiles = collect($files->all())->merge($studioDelivery)->sort(fn ($a, $b) => strnatcasecmp($a->original_filename, $b->original_filename))->values();
        $missing = $studioFiles->filter(fn ($studioFile) => ! $studioFile->isAvailable() || $studioFile->status !== 'approved'
            || (! $studioDelivery->contains('uuid', $studioFile->uuid) && ! $files->contains(fn ($file) => $file->uuid === ($inclusions[$studioFile->uuid]['file_uuid'] ?? null) && $file->verified_at)));
        $blockers = [];
        $processing = $event->studioFiles()->where('kind', 'studio_video')->where('is_current', false)->whereNotIn('status', ['superseded', 'replacement_conflict', 'withdrawn'])->where('upload_status', 'complete')->count();
        if ($processing) {
            $blockers[] = $processing.' studio files still need security scanning or processing.';
        }
        if (! $batch) {
            $blockers[] = 'No concert video queue has been registered by the laptop uploader.';
        } elseif ($files->isEmpty()) {
            $blockers[] = 'The concert video queue is empty. Add the final video files in the laptop uploader.';
        } elseif ($verified < $files->count()) {
            $blockers[] = ($files->count() - $verified).' queued videos still need upload verification.';
        }
        if ($batch && ! $batch->completed_at) {
            $blockers[] = 'The uploader has not confirmed Finished Uploading.';
        }
        if (($editing?->status_override ?? $editing?->status) !== 'complete') {
            $blockers[] = 'Concert editing (3.2) is not complete.';
        }
        if (! $quality['complete']) {
            $blockers[] = 'Quality check (3.3) has '.$quality['checked'].' of 20 checks confirmed.';
        }
        if ($missing->isNotEmpty()) {
            $blockers[] = $missing->count().' studio videos/slideshows need approval and inclusion as separate concert videos.';
        }
        if (! $event->concertBookingItem?->concert) {
            $blockers[] = 'No concert video record is linked to this event.';
        }
        if ($batch?->completed_at && $deliveryFiles->contains(fn ($file) => ! $file->asset || $file->asset->status->value !== 'available')) {
            $blockers[] = 'One or more uploaded videos are no longer available.';
        }

        $blockerLinks = collect();
        if (($editing?->status_override ?? $editing?->status) !== 'complete') {
            $blockerLinks->push(['label' => 'Complete concert editing', 'url' => route('admin.concert-tracker.tasks.show', [$event, 'concert_edited'])]);
        }
        if (! $quality['complete']) {
            $blockerLinks->push(['label' => 'Complete quality check', 'url' => route('admin.concert-tracker.tasks.show', [$event, 'quality_check'])]);
        }
        if ($missing->isNotEmpty()) {
            $blockerLinks->push(['label' => 'Review studio videos & slideshows', 'url' => route('admin.concert-tracker.tasks.show', [$event, 'slideshow_received'])]);
        }

        return compact('blockerLinks', 'batch', 'files', 'deliveryFiles', 'studioFiles', 'inclusions', 'verified', 'blockers') + [
            'queued' => $files->count(), 'percent' => $files->isEmpty() ? 0 : (int) floor(100 * $verified / $files->count()),
            'ready' => $batch && $files->isNotEmpty() && ! $blockers,
            'completedAt' => collect([$batch?->completed_at, $editing?->completed_at, $tasks->get('quality_check')?->completed_at])
                ->merge(collect($batch?->studio_delivery['files'] ?? [])->pluck('confirmed_at'))->merge($studioFiles->pluck('reviewed_at'))->merge(collect($inclusions)->pluck('confirmed_at'))
                ->filter()->map(fn ($date) => Carbon::parse($date))->max(),
        ];
    }

    public function status(SchedulingEvent $event): array
    {
        $data = $this->page($event);

        return ['key' => $data['ready'] ? 'complete' : ($data['batch'] ? 'in_progress' : 'waiting'),
            'label' => $data['ready'] ? 'Ready for studio' : ($data['queued'] && $data['verified'] === $data['queued'] ? 'Verified · checks pending' : ($data['queued'] ? $data['verified'].' / '.$data['queued'].' verified' : 'Waiting for uploads')),
            'detail' => $data['ready'] ? 'All queued videos verified, Finished Uploading recorded, editing and quality checks complete, studio media accounted for.' : implode(' ', $data['blockers']),
            'sourceUrl' => route('admin.concert-tracker.tasks.show', [$event, 'video_uploaded']),
            'completedAt' => $data['ready'] ? $data['completedAt'] : null,
            'activity' => $data['batch']?->completed_at ? 'Finished uploading '.$data['batch']->completed_at->format('j M Y, g:i a').' · '.($data['batch']->completedBy?->name ?? 'Former staff member') : null];
    }

    public function saveInclusions(SchedulingEvent $event, User $actor, string $batchUuid, array $input): void
    {
        DB::transaction(function () use ($event, $actor, $batchUuid, $input): void {
            SchedulingEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();
            $batch = ConcertVideoBatch::where('scheduling_event_id', $event->id)->latest('id')->lockForUpdate()->firstOrFail();
            abort_unless($batch->uuid === $batchUuid, 409, 'The concert upload queue changed. Reload before confirming studio media.');
            $allowed = $batch->files()->whereNotNull('verified_at')->pluck('uuid')->all();
            $result = [];
            foreach ($event->studioFiles()->where('kind', 'studio_video')->where('is_current', true)->get() as $file) {
                $target = $input[$file->uuid] ?? null;
                if (! $target) {
                    continue;
                }
                abort_unless($file->isAvailable() && $file->status === 'approved' && in_array($target, $allowed, true), 422, 'Choose a verified export for each approved studio file.');
                $result[$file->uuid] = ['file_uuid' => $target, 'user_id' => $actor->id, 'confirmed_at' => now()->toIso8601String()];
            }
            $batch->update(['studio_inclusions' => $result]);
        });
    }
}
