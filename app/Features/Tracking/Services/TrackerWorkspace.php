<?php

namespace App\Features\Tracking\Services;

use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Tracking\Support\CompetitionTrackerTaskCatalog;
use App\Features\Tracking\Support\ConcertTrackerTaskCatalog;
use Illuminate\Support\Collection;

class TrackerWorkspace
{
    public function navigation(SchedulingEvent $event, string $key): array
    {
        $competition = $event->event_type->value === 'competition';
        $catalog = $competition ? app(CompetitionTrackerTaskCatalog::class)->forPhase('all') : app(ConcertTrackerTaskCatalog::class)->all();
        $current = $catalog->firstWhere('key', $key);
        $phase = $current['phase'] ?? 'booking';
        $phases = $competition ? CompetitionTrackerTaskCatalog::PHASES : ConcertTrackerTaskCatalog::PHASES;
        $url = fn ($task) => route($competition ? 'admin.competition-tracker.tasks.show' : 'admin.concert-tracker.tasks.show', [$event, $task['key']]);

        return [
            'phaseLinks' => collect($phases)->map(fn ($label, $value) => ['label' => $label, 'url' => $url($catalog->firstWhere('phase', $value)), 'current' => $phase === $value])->values()->all(),
            'taskLinks' => $catalog->filter(fn ($task) => $competition || $task['phase'] === $phase)->map(fn ($task) => ['label' => $task['numbered_label'], 'url' => $url($task), 'current' => $task['key'] === $key])->values()->all(),
            'refreshUrl' => route('admin.event-tracker.status', [$event, $key]),
            'navigationLabel' => $competition ? 'Competition tasks' : 'Concert tasks',
            'issuesUrl' => $event->cancelled_at ? null : route('admin.event-tracker.follow-ups', $event),
            'issueCount' => $event->cancelled_at ? 0 : app(TrackerFollowUps::class)->forEvent($event)->count(),
        ];
    }

    public function nextActions(Collection $tasks): array
    {
        return $tasks->filter(fn ($task, $key) => ! in_array($task['key'], ['complete', 'not_required'], true)
            && ! ($task['informational'] ?? false)
            && (! in_array($key, ['concert_week_email', 'post_concert_email', 'final_numbers_email'], true) || ! ($task['dueDate'] ?? null)?->isFuture()))
            ->sortBy(fn ($task) => ($task['overdue'] ?? false) ? 0 : (($task['attention'] ?? false) || ($task['key'] ?? '') === 'failed' ? 1 : 2))
            ->take(3)->map(fn ($task, $key) => [
                'label' => $this->actionLabel($key, $task), 'url' => $task['detailUrl'],
                'detail' => $task['detail'],
            ])->values()->all();
    }

    public function statusBar(SchedulingEvent $event, string $key, array $context): array
    {
        abort_if($event->cancelled_at, 404);
        if ($event->event_type->value === 'competition') {
            return app(CompetitionTrackerBar::class)->page(app(CompetitionTracker::class)->detail($event, $key), $context);
        }
        abort_unless($event->event_type->value === 'concert', 404);
        $detail = app(ConcertTracker::class)->detail($event, $key);
        $method = match ($key) {
            'concert_edited' => 'editingPage', 'quality_check' => 'qualityPage', 'video_titles' => 'videoTitlesPage',
            'slideshow_received' => 'studioMediaPage', 'video_uploaded' => 'videoUploadsPage', 'invoice_sent' => 'invoicePage',
            'director_corrections', 'photo_release', 'final_release' => 'releasePage',
            'final_numbers_email', 'concert_week_email', 'post_concert_email', 'approval_link_email' => 'emailPage',
            default => 'sourcePage',
        };
        if ($key === 'booking_received' && $event->concertBookingItem?->booking) {
            return app(BookingTrackerBar::class)->page($event->concertBookingItem->booking, $context);
        }

        return app(BookingTrackerBar::class)->$method($detail, $context);
    }

    private function actionLabel(string $key, array $task): string
    {
        return match ($key) {
            'event_details' => 'Complete event details', 'booking_received' => 'Review booking & services',
            'programme', 'programme_prepared' => 'Confirm programme',
            'crew', 'crew_ready' => ($task['waitingCrew'] ?? []) ? 'Review outstanding acknowledgements' : 'Review crew and shift times',
            'photos', 'photos_uploaded' => 'Check photo upload progress', 'videos' => 'Resolve video uploads',
            'media_ready_email' => 'Review media-ready messages',
            'follow_ups' => 'Resolve follow-ups', 'concert_edited' => 'Complete concert editing',
            'quality_check' => 'Complete quality check', 'video_uploaded' => 'Resolve video readiness',
            'video_titles' => 'Review and publish video titles', 'slideshow_received' => 'Review studio files',
            'approval_link_email' => 'Review approval email', 'director_corrections' => 'Review studio corrections',
            'photo_release' => 'Review photo release', 'invoice_sent' => 'Review invoice & payment',
            'final_release' => 'Check studio release', 'final_numbers_received' => 'Confirm seats & families',
            default => 'Review '.strtolower($task['definition']['label'] ?? $task['label']),
        };
    }
}
