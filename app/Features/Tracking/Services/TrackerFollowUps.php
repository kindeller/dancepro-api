<?php

namespace App\Features\Tracking\Services;

use App\Features\Scheduling\Models\SchedulingEvent;
use Illuminate\Support\Collection;

class TrackerFollowUps
{
    public function forEvent(SchedulingEvent $event): Collection
    {
        abort_if($event->cancelled_at, 404);
        if ($event->event_type->value === 'competition') {
            $detail = app(CompetitionTracker::class)->detail($event, 'follow_ups');

            return $detail['issues']->map(fn ($issue) => $issue + ['state' => 'Needs attention', 'notes' => collect(), 'date' => null, 'assignee' => null, 'administrative' => false])
                ->concat($detail['administrativeFollowUps']->map(fn ($issue) => $issue + ['assignee' => null, 'administrative' => true]));
        }
        $tasks = app(ConcertTracker::class)->statusesForEvents(collect([$event]))->get($event->id);

        return $tasks->filter(fn ($status) => $status['key'] === 'failed' || $status['overdue'] || in_array($status['override']?->follow_up_status, ['open', 'waiting'], true))
            ->map(fn ($status) => [
                'label' => $status['definition']['numbered_label'], 'state' => $status['override']?->follow_up_status && $status['override']->follow_up_status !== 'none' ? BookingTrackerBar::FOLLOW_UP_STATUSES[$status['override']->follow_up_status] : $status['label'],
                'url' => $status['detailUrl'], 'notes' => $status['override']?->notes ?? collect(),
                'date' => $status['override']?->follow_up_date ?? $status['dueDate'], 'assignee' => $status['assignee'],
                'taskKey' => $status['definition']['key'], 'detail' => $status['detail'], 'administrative' => in_array($status['override']?->follow_up_status, ['open', 'waiting'], true),
            ])->values();
    }
}
