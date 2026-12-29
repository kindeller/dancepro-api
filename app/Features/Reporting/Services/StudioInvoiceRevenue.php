<?php

namespace App\Features\Reporting\Services;

use App\Features\Bookings\Support\ConcertBookingItemType;
use App\Features\StudioBilling\Models\StudioInvoice;
use Illuminate\Support\Collection;

class StudioInvoiceRevenue
{
    /** Allocate once across the booking's events, before any report filters. */
    public function allocations(): array
    {
        $rows = [];
        $unallocated = 0;
        foreach (StudioInvoice::query()->where('status', 'issued')->with(['payments', 'booking.items.concert' => fn ($query) => $query->withTrashed()])->get() as $invoice) {
            $paid = $invoice->paidCents();
            $balance = $invoice->balanceCents();
            $items = $invoice->booking?->items ?? collect();
            $videoOnly = collect($invoice->lines)->isNotEmpty() && collect($invoice->lines)->every(fn ($line) => str_contains(mb_strtolower($line['description'] ?? ''), 'concert video'));
            if ($videoOnly) {
                $items = $items->where('item_type', ConcertBookingItemType::Concert);
            }
            // Retain cancelled recipients of an issued invoice so later cancellations do not redistribute historical revenue.
            $recipients = $items->sortBy('id')->values();
            if ($recipients->isEmpty()) {
                $unallocated += $paid;

                continue;
            }
            foreach ($recipients as $index => $item) {
                $concert = $item->concert;
                if (! $concert) {
                    $unallocated += $this->share($paid, $recipients, $index);

                    continue;
                }
                $rows[$concert->uuid] ??= ['paid' => 0, 'unpaid' => 0, 'shared' => false];
                $rows[$concert->uuid]['paid'] += $this->share($paid, $recipients, $index);
                $rows[$concert->uuid]['unpaid'] += $this->share($balance, $recipients, $index);
                $rows[$concert->uuid]['shared'] = $rows[$concert->uuid]['shared'] || $recipients->count() > 1;
            }
        }

        return ['events' => $rows, 'unallocated' => $unallocated];
    }

    private function share(int $amount, Collection $events, int $index): int
    {
        return intdiv($amount, $events->count()) + ($index < $amount % $events->count() ? 1 : 0);
    }
}
