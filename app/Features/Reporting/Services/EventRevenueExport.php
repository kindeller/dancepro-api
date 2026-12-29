<?php

namespace App\Features\Reporting\Services;

class EventRevenueExport
{
    public function write(array $data): void
    {
        $stream = fopen('php://output', 'w');
        fputcsv($stream, ['Event', 'Studio', 'Date', 'Days', 'Photo cash', 'Video cash', 'Mixed/other cash', 'Completed refunds', 'Studio invoice share', 'Unpaid invoice share', 'Actual net revenue', 'Target', 'Over/under percent', 'Over/under dollars', 'Routines', 'Crew wages', 'Expenses', 'Income/routine', 'Profit/routine', 'Income/day', 'Profit/day', 'Estimated profit', 'Cost source', 'Costs incomplete']);
        foreach ($data['rows'] as $row) {
            $amount = fn ($key) => $row[$key] === null ? '' : $row[$key] / 100;
            fputcsv($stream, [$this->text($row['name']), $this->text($row['studio'] ?? ''), $row['date']?->toDateString(), $row['days'],
                $amount('photo'), $amount('video'), $amount('mixed'), $amount('refunds'), $amount('invoice_paid'), $amount('invoice_unpaid'), $amount('actual'), $amount('target'), $row['over_under_percent'], $amount('over_under'), $row['routines'],
                $amount('crew'), $amount('expenses'), $amount('income_per_routine'), $amount('profit_per_routine'), $amount('income_per_day'), $amount('profit_per_day'), $amount('profit'), $row['cost_source'], $row['cost_missing'] ? 'Yes' : 'No']);
        }
        fclose($stream);
    }

    private function text(string $value): string
    {
        return preg_match('/^[\s]*[=+@-]/u', $value) ? "'".$value : $value;
    }
}
