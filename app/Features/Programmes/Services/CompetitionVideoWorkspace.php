<?php

namespace App\Features\Programmes\Services;

use App\Features\Media\Models\MediaCollection;
use App\Features\Programmes\Models\CompetitionVideoBatch;
use App\Features\Programmes\Models\CompetitionVideoHold;
use App\Features\Programmes\Models\Programme;
use App\Features\Programmes\Models\ProgrammeUploadPlan;
use App\Features\Scheduling\Models\SchedulingEvent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CompetitionVideoWorkspace
{
    public function __construct(private readonly CompetitionProgrammeNodes $nodes) {}

    public function page(SchedulingEvent $event, array $filters): array
    {
        abort_unless($event->event_type->value === 'competition' && ! $event->cancelled_at, 404);
        $programme = Programme::where('scheduling_event_id', $event->id)->firstOrFail();
        $planId = ProgrammeUploadPlan::where('programme_id', $programme->id)->max('id');
        $plan = ProgrammeUploadPlan::findOrFail($planId);
        $nodes = collect($this->nodes->nodes($plan))->keyBy('uuid');
        $items = $nodes->filter(fn ($node) => ($node['kind'] ?? null) === 'item' && ($node['item_kind'] ?? null) !== 'break' && empty($node['merged_into_uuid']))->values();
        $batches = CompetitionVideoBatch::where('scheduling_event_id', $event->id)->with('files')->latest()->get();
        $holds = CompetitionVideoHold::where('scheduling_event_id', $event->id)->where('is_held', true)->pluck('item_uuid')->all();
        $collections = MediaCollection::where('competition_id', $event->id)->where('media_type', 'video')->with('assets')->withCount('assets')->get()->keyBy(fn ($collection) => $collection->metadata['item_uuid'] ?? '');
        $batchReadiness = $batches->mapWithKeys(fn ($batch) => [$batch->id => $this->batchReadiness($batch, $items, $programme)]);
        $routineStates = $items->mapWithKeys(function ($item) use ($collections, $holds): array {
            $collection = $collections->get($item['uuid']);
            $available = $collection && $collection->status->value === 'published' && $collection->visibility->value === 'customer' && $collection->assets->isNotEmpty()
                && $collection->assets->every(fn ($asset) => $asset->status->value === 'available' && $asset->is_visible && $asset->verified_at);

            return [$item['uuid'] => in_array($item['uuid'], $holds, true) ? 'held' : ($available ? 'available' : 'attention')];
        });
        $days = $nodes->where('kind', 'day')->values();
        $sections = $nodes->where('kind', 'section')->filter(fn ($section) => empty($filters['day']) || $section['parent_uuid'] === $filters['day'])->values();
        $items = $items->filter(function ($item) use ($filters, $nodes, $routineStates): bool {
            $section = $nodes->get($item['parent_uuid']);

            return (empty($filters['day']) || ($section['parent_uuid'] ?? null) === $filters['day'])
                && (empty($filters['section']) || $item['parent_uuid'] === $filters['section'])
                && (($filters['state'] ?? 'all') === 'all' || $routineStates[$item['uuid']] === $filters['state']);
        })->values();
        $history = DB::table('competition_video_hold_changes')->where('scheduling_event_id', $event->id)->latest('id')->limit(20)->get();
        $allItems = $nodes->where('kind', 'item')->filter(fn ($node) => ($node['item_kind'] ?? null) !== 'break' && empty($node['merged_into_uuid']))->values();

        return compact('items', 'allItems', 'batches', 'batchReadiness', 'holds', 'collections', 'routineStates', 'days', 'sections', 'nodes', 'filters', 'history');
    }

    private function batchReadiness(CompetitionVideoBatch $batch, Collection $items, Programme $programme): array
    {
        $plan = ProgrammeUploadPlan::find($batch->programme_upload_plan_id);
        $reason = match (true) {
            $batch->status !== 'open' => 'Batch completed.',
            $plan?->programme_id !== $programme->id || $plan?->programme_revision_id !== $programme->latestRevision?->id => 'This batch uses an earlier programme. Reconcile it first.',
            $batch->files->isEmpty() => 'No files registered.',
            $batch->files->contains(fn ($file) => $file->status !== 'verified' || ! $file->verified_at || blank($file->storage_key)) => 'Wait for every file to be verified.',
            $batch->files->contains(fn ($file) => ! $items->contains('uuid', $file->item_uuid)) => 'Match every file to a current routine.',
            default => null,
        };

        return ['ready' => $reason === null, 'reason' => $reason];
    }
}
