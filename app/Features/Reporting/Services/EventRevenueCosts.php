<?php

namespace App\Features\Reporting\Services;

use App\Features\Programmes\Models\Programme;
use App\Features\Reporting\Models\EventRevenueExpense;
use App\Features\Reporting\Models\EventRevenueSetting;
use App\Features\Scheduling\Services\PaymentPreviewCalculator;

class EventRevenueCosts
{
    public function calculate(array $event, ?EventRevenueSetting $setting): array
    {
        $scheduled = $event['scheduling_event'];
        $scheduled?->loadMissing('shifts.assignments.timeEntry.invoiceLine');
        $dates = $scheduled?->shifts->pluck('shift_date')->filter()->map(fn ($date) => $date->toDateString())->unique();
        $days = $setting?->days !== null ? (float) $setting->days : max(1, $dates?->count() ?? 0);
        if ($setting?->days === null && ($dates?->isEmpty() ?? true) && $event['date'] && $event['end_date']) {
            $days = max(1, $event['date']->diffInDays($event['end_date']) + 1);
        }
        $programme = $scheduled ? Programme::query()->with('latestRevision')->where('scheduling_event_id', $scheduled->id)->first() : null;
        $nodes = collect(data_get($programme?->latestRevision?->snapshot, 'nodes', []));
        $routines = $setting?->routines ?? ($programme?->latestRevision ? $nodes->where('kind', 'item')->count() : null);
        $crew = 0;
        $estimated = false;
        $missing = false;
        if ($setting?->crew_wages_cents !== null) {
            $crew = $setting->crew_wages_cents;
            $source = 'Entered wages';
        } else {
            $assignments = $scheduled?->shifts->flatMap->assignments->where('status', 'published') ?? collect();
            $source = 'Crew invoices';
            $missing = $assignments->isEmpty();
            foreach ($assignments as $assignment) {
                if ($line = $assignment->timeEntry?->invoiceLine) {
                    $crew += (int) round((float) $line->line_total * 100);
                } else {
                    $preview = app(PaymentPreviewCalculator::class)->execute($assignment);
                    $crew += (int) round(($preview['total'] ?? 0) * 100);
                    $estimated = true;
                    $missing = $missing || $preview['total'] === null || $preview['flags']->isNotEmpty();
                }
            }
            if ($estimated) {
                $source = 'Crew invoices + estimates';
            }
        }
        $expenses = (int) EventRevenueExpense::query()->where('kind', $event['kind'])->where('event_uuid', $event['uuid'])->whereNull('voided_at')->sum('amount_cents');

        return ['days' => $days, 'routines' => $routines, 'crew' => $crew, 'expenses' => $expenses,
            'cost_source' => $source, 'cost_estimated' => $estimated, 'cost_missing' => $missing,
            'target' => (int) round($days * ($setting?->target_per_day_cents ?? 200000))];
    }
}
