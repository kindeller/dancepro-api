<?php

namespace App\Features\Tracking\Services;

use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Tracking\Models\ConcertTrackerTask;
use App\Features\Tracking\Support\CompetitionTrackerTaskCatalog;
use Illuminate\Support\Facades\Gate;

class CompetitionTrackerBar
{
    public function __construct(private readonly CompetitionTracker $tracker, private readonly BookingTrackerBar $concertBar, private readonly CompetitionTrackerTaskCatalog $catalog) {}

    public function sourceUrl(SchedulingEvent $event, string $key): string
    {
        return match ($key) {
            'event_details', 'crew' => route('admin.scheduling-events.show', [$event, 'tracker_task' => $key]),
            'programme' => route('admin.programmes.show', [$event, 'tracker_task' => $key]),
            'photos' => route('admin.photo-uploads.show', [$event, 'tracker_task' => $key]),
            'videos' => route('admin.competition-videos.index', [$event, 'tracker_task' => $key]),
            'media_ready_email' => route('admin.competition-media-communications.show', $event),
            'finance' => route('admin.media-revenue.show', ['kind' => 'competition', 'eventUuid' => $event->uuid, 'tracker_task' => $key]),
            'follow_ups' => route('admin.competition-tracker.tasks.show', [$event, $key]),
            default => abort(404),
        };
    }

    public function forSourcePage(SchedulingEvent $event): ?array
    {
        if (! Gate::allows('manageScheduling') || $event->event_type->value !== 'competition' || $event->cancelled_at) {
            return null;
        }
        $allowed = match (request()->route()?->getName()) {
            'admin.scheduling-events.show' => ['event_details', 'crew'],
            'admin.programmes.show' => ['programme'],
            'admin.competition-gallery.show', 'admin.photo-uploads.show' => ['photos'],
            'admin.competition-videos.index' => ['videos'],
            'admin.media-revenue.show' => ['finance'],
            'admin.competition-media-communications.show' => ['media_ready_email'],
            default => [],
        };
        if (! $allowed) {
            return null;
        }
        $requested = request()->query('tracker_task');
        $key = is_string($requested) && in_array($requested, $allowed, true) ? $requested : $allowed[0];

        return $this->page($this->tracker->detail($event, $key), session('competition_tracker_context', []));
    }

    public function page(array $detail, array $context = []): array
    {
        $event = $detail['event'];
        $key = $detail['definition']['key'];
        $status = $detail['status'];
        $task = $status['trackerTask'] ?? new ConcertTrackerTask([
            'scope_type' => 'competition', 'scope_id' => $event->id, 'task_key' => $key,
            'status' => 'not_started', 'follow_up_status' => 'none',
        ]);
        if (! $task->exists) {
            $task->setRelation('assignee', null)->setRelation('notes', collect());
        }

        return [
            'event' => $event, 'definition' => $detail['definition'], 'task' => $task, 'status' => $status,
            'statusTone' => $status['tone'] === 'failed' ? 'overdue' : $status['tone'],
            'context' => $event->name.' · '.$event->displayDateRange(),
            'automaticOnly' => true, 'automaticHelp' => $status['detail'],
            'statusCaption' => match ($key) {
                'event_details', 'crew' => 'Automatic from event availability',
                'programme' => 'Automatic from programme confirmation',
                'photos' => 'Automatic from verified photo contributions',
                'videos' => 'Automatic from available competition videos',
                'follow_ups' => 'Automatic from recorded issues and open follow-ups',
                'media_ready_email' => 'Automatic from saved message delivery status',
                'finance' => 'Informational · recorded figures',
            },
            'dueDate' => $status['dueDate'], 'overdue' => $status['overdue'],
            'assignees' => $this->concertBar->assignees()->orderBy('name')->get(),
            'statuses' => BookingTrackerBar::STATUSES, 'followUpStatuses' => BookingTrackerBar::FOLLOW_UP_STATUSES,
            'updateUrl' => route('admin.competition-tracker.tasks.update', [$event, $key]),
            'eventUrl' => $key === 'event_details' ? null : route('admin.scheduling-events.show', $event),
            'returnUrl' => route('admin.concert-tracker.index', ['kind' => 'competition'] + ($context ?: [
                'view' => 'date', 'year' => $event->event_date?->year ?? now()->year, 'phase' => $detail['definition']['phase'],
            ])),
            'returnLabel' => '← Back to event tracker',
            'taskLinks' => $this->catalog->forPhase('all')->map(fn ($definition) => [
                'label' => $definition['numbered_label'],
                'url' => route('admin.competition-tracker.tasks.show', [$event, $definition['key']]), 'current' => $definition['key'] === $key,
            ])->all(),
        ];
    }
}
