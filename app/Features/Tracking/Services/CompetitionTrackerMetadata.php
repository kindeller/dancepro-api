<?php

namespace App\Features\Tracking\Services;

use App\Features\Tracking\Models\ConcertTrackerTask;
use App\Features\Tracking\Support\CompetitionTrackerStatus;
use App\Features\Tracking\Support\CompetitionTrackerTaskCatalog;
use Illuminate\Support\Collection;

class CompetitionTrackerMetadata
{
    public function __construct(private readonly CompetitionTrackerTaskCatalog $catalog) {}

    public function apply(Collection $rows): Collection
    {
        $records = ConcertTrackerTask::with(['assignee', 'notes.user'])->where('scope_type', 'competition')
            ->whereIn('scope_id', $rows->pluck('event.id'))->get()->groupBy('scope_id');
        $definitions = $this->catalog->forPhase('all')->keyBy('key');

        return $rows->map(function (array $row) use ($records, $definitions): array {
            $tasks = $records->get($row['event']->id, collect())->keyBy('task_key');
            $pending = $tasks->filter(fn ($task) => $task->task_key !== 'finance' && $definitions->has($task->task_key)
                && in_array($task->follow_up_status, ['open', 'waiting'], true));
            $row['administrativeFollowUps'] = $pending->map(fn ($task) => [
                'label' => $definitions[$task->task_key]['numbered_label'], 'state' => BookingTrackerBar::FOLLOW_UP_STATUSES[$task->follow_up_status],
                'date' => $task->follow_up_date, 'notes' => $task->notes, 'assignee' => $task->assignee, 'taskKey' => $task->task_key,
                'url' => route('admin.competition-tracker.tasks.show', [$row['event'], $task->task_key]),
            ])->values();
            if ($pending->isNotEmpty() && $row['tasks']->has('follow_ups')) {
                $count = $row['issues']->count() + $pending->count();
                $previous = $row['tasks']['follow_ups'];
                $row['tasks']->put('follow_ups', CompetitionTrackerStatus::make('failed', $count.' to resolve',
                    ($row['issues']->isNotEmpty() ? $previous['detail'].' · ' : '').'Open follow-ups: '.$row['administrativeFollowUps']->pluck('label')->join(', '),
                    $previous['detailUrl'], true));
            }
            $row['tasks'] = $row['tasks']->map(function (array $status, string $key) use ($tasks, $row): array {
                $task = $tasks->get($key);
                $open = ! in_array($status['key'], ['complete', 'not_required'], true);
                $due = $open ? ($task?->due_date_override ?? $status['dueDate']) : null;
                $overdue = $due?->isBefore(today()) ?? false;
                $followUp = $task && in_array($task->follow_up_status, ['open', 'waiting'], true);
                $status['dueDate'] = $due;
                $status['overdue'] = $overdue;
                $status['tone'] = $overdue ? 'overdue' : $status['key'];
                $status['attention'] = ($status['sourceAttention'] ?? false) || $overdue || $followUp;
                $status['assignee'] = $task?->assignee;
                $status['note_count'] = $task?->notes->count() ?? 0;
                $status['activity'] = $followUp ? 'Follow up: '.BookingTrackerBar::FOLLOW_UP_STATUSES[$task->follow_up_status]
                    .($task->follow_up_date ? ' · '.$task->follow_up_date->format('j M') : '') : null;
                $status['trackerTask'] = $task;
                $status['sourceUrl'] = $status['detailUrl'];
                $status['detailUrl'] = route('admin.competition-tracker.tasks.show', [$row['event'], $key]);

                return $status;
            });
            $row['processComplete'] = $row['tasks']->reject(fn ($status) => $status['informational'] ?? false)
                ->every(fn ($status) => in_array($status['key'], ['complete', 'not_required'], true)) && $pending->isEmpty();

            return $row;
        });
    }
}
