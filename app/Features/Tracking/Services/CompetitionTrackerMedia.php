<?php

namespace App\Features\Tracking\Services;

use App\Features\Media\Models\MediaCollection;
use App\Features\Programmes\Models\CompetitionVideoBatch;
use App\Features\Programmes\Models\CompetitionVideoHold;
use App\Features\Programmes\Models\Programme;
use App\Features\Programmes\Models\ProgrammePhotoGallery;
use App\Features\Programmes\Models\ProgrammeUploadPlan;
use App\Features\Programmes\Services\CompetitionProgrammeNodes;
use App\Features\Programmes\Services\CompetitionSectionReadiness;
use App\Features\Programmes\Services\ProgrammeUploadRoles;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Tracking\Support\CompetitionTrackerStatus as Status;
use Illuminate\Support\Collection;

class CompetitionTrackerMedia
{
    public function __construct(private readonly CompetitionSectionReadiness $readiness, private readonly CompetitionProgrammeNodes $nodes, private readonly ProgrammeUploadRoles $roles) {}

    public function forEvent(SchedulingEvent $event, ?Programme $programme): array
    {
        $gallery = ProgrammePhotoGallery::where('scheduling_event_id', $event->id)->first();
        // Avoid sorting large programme snapshots when there is no active gallery yet.
        $planId = $gallery?->programme_upload_plan_id ?? ($programme ? ProgrammeUploadPlan::where('programme_id', $programme->id)->max('id') : null);
        $plan = $planId ? ProgrammeUploadPlan::find($planId) : null;
        $invalidPlan = $plan && (($plan->snapshot['event_type'] ?? null) !== 'competition' || ! is_array($plan->snapshot['nodes'] ?? null) || $plan->programme_id !== $programme?->id);
        $roles = collect($this->roles->forEvent($event)['roles']);
        $nodes = collect($plan && ! $invalidPlan ? $this->nodes->nodes($plan) : ($programme?->latestRevision?->snapshot['nodes'] ?? []));
        $items = $nodes->where('kind', 'item')->filter(fn ($node) => ($node['item_kind'] ?? 'dance') !== 'break' && empty($node['merged_into_uuid']))->keyBy('uuid');
        $sections = $plan && ! $invalidPlan ? collect($this->readiness->forPlan($event, $plan)) : collect();
        $activeSections = $sections->reject(fn ($section) => $section['status'] === 'no_items');
        $photoRequired = $roles->contains('media_type', 'photo') || $gallery !== null || $roles->isEmpty();
        $ready = $activeSections->where('ready', true)->count();
        $photoSetup = $invalidPlan || $activeSections->contains(fn ($section) => in_array($section['status'], ['needs_setup', 'needs_attention'], true));
        $photos = ! $photoRequired
            ? Status::make('not_required', 'Not required', 'No photography role is configured for this event.', route('admin.scheduling-events.show', $event))
            : Status::make($photoSetup ? 'failed' : ($activeSections->isNotEmpty() && $ready === $activeSections->count() ? 'complete' : 'waiting'),
                $photoSetup ? 'Needs attention' : ($activeSections->isEmpty() ? 'Waiting' : $ready.'/'.$activeSections->count().' sections ready'),
                $activeSections->isEmpty() ? 'Prepare the programme and uploader plan to track section contributions.' : $ready.' of '.$activeSections->count().' sections have all required contributions complete and verified. Open Photos for role details and administrator exceptions.',
                route('admin.photo-uploads.show', $event), $photoSetup);
        $batches = CompetitionVideoBatch::with('files')->where('scheduling_event_id', $event->id)->get();
        $files = $batches->flatMap->files;
        $holds = CompetitionVideoHold::where('scheduling_event_id', $event->id)->where('is_held', true)->count();
        $collections = MediaCollection::with('assets')->where('competition_id', $event->id)->where('media_type', 'video')->get();
        $available = $collections->filter(fn ($collection) => $collection->status->value === 'published' && $collection->visibility->value === 'customer'
            && $items->has($collection->metadata['item_uuid'] ?? '')
            && $collection->assets->isNotEmpty() && $collection->assets->every(fn ($asset) => $asset->status->value === 'available' && $asset->is_visible && $asset->verified_at !== null))
            ->map(fn ($collection) => $collection->metadata['item_uuid'])->unique()->count();
        $unmatched = $files->filter(fn ($file) => ! $file->item_uuid || ! $items->has($file->item_uuid))->count();
        $pending = $files->filter(fn ($file) => $file->status !== 'verified' || $file->verified_at === null)->count();
        $openBatches = $batches->filter(fn ($batch) => $batch->status !== 'complete' || $batch->completed_at === null)->count();
        $needsCompletion = $batches->filter(fn ($batch) => $batch->status !== 'complete' && $batch->files->isNotEmpty()
            && $batch->files->every(fn ($file) => $file->status === 'verified' && $file->verified_at !== null && filled($file->storage_key) && $items->has($file->item_uuid)))->count();
        $failedFiles = $files->where('status', 'failed')->count();
        $staleBatches = $programme?->latestRevision ? $batches->filter(function ($batch) use ($programme): bool {
            return ! ProgrammeUploadPlan::whereKey($batch->programme_upload_plan_id)->where('programme_revision_id', $programme->latestRevision->id)->exists();
        })->count() : 0;
        $videoRequired = $roles->contains('media_type', 'video') || $batches->isNotEmpty() || $collections->isNotEmpty() || $holds > 0 || $roles->isEmpty();
        $videoIssues = $holds + $unmatched + $failedFiles + $needsCompletion + $staleBatches;
        $videoComplete = $items->isNotEmpty() && $available === $items->count() && $videoIssues + $pending + $openBatches === 0;
        $videos = ! $videoRequired
            ? Status::make('not_required', 'Not required', 'No videography role is configured for this event.', route('admin.scheduling-events.show', $event))
            : Status::make($videoIssues ? 'failed' : ($videoComplete ? 'complete' : ($pending || $openBatches ? 'in_progress' : 'waiting')), $holds ? $holds.' HOLD'.($holds === 1 ? '' : 's') : ($items->isEmpty() ? 'Waiting' : $available.'/'.$items->count().' routines available'),
                $available.' routines available · '.$batches->where('status', 'complete')->count().' completed batches · '.$pending.' unverified files · '.$unmatched.' unmatched files · '.$openBatches.' incomplete batches · '.$holds.' HOLDs. All valid clips in a completed batch are delivered together.',
                route('admin.competition-videos.index', $event), $videoIssues > 0);
        $issues = collect();
        if ($photoRequired && $photoSetup) {
            $issues->push(['label' => 'Photo roles or programme need reconciliation', 'url' => route('admin.photo-uploads.show', $event)]);
        }
        foreach (['HOLD|HOLDs' => $holds, 'unmatched file|unmatched files' => $unmatched, 'failed transfer|failed transfers' => $failedFiles, 'video batch ready to complete|video batches ready to complete' => $needsCompletion, 'video batch from an earlier programme|video batches from an earlier programme' => $staleBatches] as $labels => $count) {
            if ($count) {
                $label = explode('|', $labels)[$count === 1 ? 0 : 1];
                $problemBatch = match ($labels) {
                    'unmatched file|unmatched files' => $batches->first(fn ($batch) => $batch->files->contains(fn ($file) => ! $items->has($file->item_uuid))),
                    'failed transfer|failed transfers' => $batches->first(fn ($batch) => $batch->files->contains('status', 'failed')),
                    'video batch from an earlier programme|video batches from an earlier programme' => $batches->first(fn ($batch) => ! ProgrammeUploadPlan::whereKey($batch->programme_upload_plan_id)->where('programme_revision_id', $programme?->latestRevision?->id)->exists()),
                    default => $batches->first(fn ($batch) => $batch->status !== 'complete'),
                };
                $anchor = $labels === 'HOLD|HOLDs'
                    ? '#routine-'.CompetitionVideoHold::where('scheduling_event_id', $event->id)->where('is_held', true)->value('item_uuid')
                    : ($problemBatch ? '#batch-'.$problemBatch->uuid : '');
                $issues->push(['label' => $count.' '.$label, 'url' => route('admin.competition-videos.index', ['schedulingEvent' => $event, 'state' => $labels === 'HOLD|HOLDs' ? 'held' : 'all']).$anchor]);
            }
        }
        $laterReady = false;
        $dayDates = $nodes->where('kind', 'day')->pluck('date', 'uuid');
        $orderedSections = $nodes->where('kind', 'section')->sort(fn ($a, $b) => strcmp($dayDates->get($a['parent_uuid'], ''), $dayDates->get($b['parent_uuid'], ''))
            ?: strnatcasecmp($a['number'] ?? '', $b['number'] ?? ''));
        foreach ($orderedSections->reverse() as $section) {
            $readiness = $sections->get($section['uuid']);
            if ($readiness['ready'] ?? false) {
                $laterReady = true;
            } elseif ($photoRequired && $laterReady && ($readiness['status'] ?? null) === 'waiting') {
                $missingRoles = collect($readiness['roles'])->where('outstanding', '>', 0)->map(fn ($role) => $role['name'].': '.$role['outstanding'].' routine contributions')->join(' · ');
                $issues->push(['label' => '⚠️ Section '.$section['number'].' '.$section['title'].' is still waiting while later sections are ready. '.$missingRoles,
                    'tone' => 'caution', 'url' => route('admin.photo-uploads.show', ['schedulingEvent' => $event, 'day' => $section['parent_uuid'], 'section' => $section['uuid']])]);
            }
        }
        $days = $photoRequired ? $this->days($nodes, $sections) : collect();

        return compact('photos', 'videos', 'issues', 'days');
    }

    private function days(Collection $nodes, Collection $sections): Collection
    {
        return $nodes->where('kind', 'day')->map(function ($day) use ($nodes, $sections): array {
            $children = $nodes->where('kind', 'section')->where('parent_uuid', $day['uuid'])->map(fn ($section) => ['title' => $section['number'].' '.$section['title'], 'label' => $sections->get($section['uuid'])['label'] ?? 'Waiting for uploader plan']);

            return ['date' => $day['date'] ?? null, 'title' => $day['title'], 'sections' => $children->values()];
        })->values();
    }
}
