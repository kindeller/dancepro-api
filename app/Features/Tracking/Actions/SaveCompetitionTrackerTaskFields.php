<?php

namespace App\Features\Tracking\Actions;

use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Tracking\Models\ConcertTrackerTask;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

class SaveCompetitionTrackerTaskFields
{
    public function __construct(private readonly SaveConcertTrackerTaskFields $save) {}

    public function execute(SchedulingEvent $event, string $key, User $actor, array $input): ConcertTrackerTask
    {
        $task = $this->save->execute('competition', $event->id, $key, $actor,
            Arr::only($input, ['due_date_override', 'assignee_user_id', 'follow_up_status', 'follow_up_date', 'note']));
        Cache::forget('competition-tracker-attention:'.($event->event_date?->year ?? now()->year));

        return $task;
    }
}
