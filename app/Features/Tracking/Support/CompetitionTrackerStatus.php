<?php

namespace App\Features\Tracking\Support;

use Carbon\CarbonInterface;

class CompetitionTrackerStatus
{
    public static function make(string $key, string $label, string $detail, string $url, bool $attention = false, ?CarbonInterface $due = null): array
    {
        $open = ! in_array($key, ['complete', 'not_required'], true);
        $overdue = $open && $due?->isBefore(today());

        return ['key' => $key, 'tone' => $overdue ? 'overdue' : $key, 'label' => $label, 'detail' => $detail,
            'detailUrl' => $url, 'sourceAttention' => $attention, 'attention' => $attention || $overdue, 'dueDate' => $open ? $due : null,
            'overdue' => (bool) $overdue, 'skip' => false, 'rowspan' => 1, 'activity' => null, 'assignee' => null, 'note_count' => 0];
    }
}
