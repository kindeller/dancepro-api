<?php

namespace App\Features\Tracking\Actions;

use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Tracking\Models\ConcertTrackerTask;
use App\Features\Tracking\Services\ConcertTracker;
use App\Features\Tracking\Support\CompetitionTrackerTaskCatalog;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class ResolveTrackerFollowUp
{
    public function __construct(private readonly SaveConcertTrackerTaskFields $save) {}

    public function execute(SchedulingEvent $event, string $key, User $actor): void
    {
        abort_if($event->cancelled_at, 404);
        if ($event->event_type->value === 'competition') {
            abort_unless($key !== 'finance' && app(CompetitionTrackerTaskCatalog::class)->forPhase('all')->contains('key', $key), 404);
            $task = ConcertTrackerTask::where('scope_type', 'competition')->where('scope_id', $event->id)->where('task_key', $key)->first();
            abort_unless($task && in_array($task->follow_up_status, ['open', 'waiting'], true), 409, 'This task has no open administrative follow-up.');
            app(SaveCompetitionTrackerTaskFields::class)->execute($event, $key, $actor, ['follow_up_status' => 'resolved', 'follow_up_date' => null]);
        } else {
            abort_unless($event->event_type->value === 'concert', 404);
            $status = app(ConcertTracker::class)->statusesForEvents(collect([$event]))->get($event->id)->get($key);
            $task = $status['override'] ?? null;
            abort_unless($task && in_array($task->follow_up_status, ['open', 'waiting'], true), 409, 'This task has no open administrative follow-up.');
            $this->save->execute($task->scope_type, $task->scope_id, $key, $actor, ['follow_up_status' => 'resolved', 'follow_up_date' => null]);
            Cache::forget('concert-tracker-attention:v2:'.$event->event_date?->year);
        }
    }
}
