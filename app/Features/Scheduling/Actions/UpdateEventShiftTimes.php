<?php

namespace App\Features\Scheduling\Actions;

use App\Features\Scheduling\Models\SchedulingEvent;
use Illuminate\Support\Facades\DB;

class UpdateEventShiftTimes
{
    public function __construct(private readonly UpdateSchedulingShiftTimes $updateTimes, private readonly ResetAssignmentAcknowledgements $resetAcknowledgements) {}

    public function execute(SchedulingEvent $event, array $rows): void
    {
        DB::transaction(function () use ($event, $rows): void {
            SchedulingEvent::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $before = $this->resetAcknowledgements->captureEvent($event);
            $changed = false;
            foreach ($rows as $row) {
                if (blank($row['start_time'] ?? null) && blank($row['finish_time'] ?? null)) {
                    continue;
                }
                $shift = $event->shifts()->where('uuid', $row['uuid'])->lockForUpdate()->firstOrFail();
                $savedFinish = $shift->estimated_finish_at?->copy()->subMinutes($shift->requires_set_down ? 20 : 0)->format('H:i');
                if ($shift->starts_at?->format('H:i') === $row['start_time'] && $savedFinish === $row['finish_time']) {
                    continue;
                }
                $previous = collect(['posted_arrival_at', 'starts_at', 'estimated_finish_at'])->map(fn ($field) => $shift->$field?->toDateTimeString())->all();
                $this->updateTimes->execute($shift, $row['start_time'], $row['finish_time'], notify: false);
                $current = collect(['posted_arrival_at', 'starts_at', 'estimated_finish_at'])->map(fn ($field) => $shift->$field?->toDateTimeString())->all();
                $changed = $changed || $previous !== $current;
            }
            if ($changed) {
                $this->resetAcknowledgements->execute($event, 'The arrival or shift times changed', $before);
            }
        });
    }
}
