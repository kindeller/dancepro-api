<?php

namespace App\Features\Reporting\Services;

use App\Features\Orders\Models\Order;
use App\Features\Orders\Services\OrderFinancials;
use App\Features\Reporting\Models\EventRevenueSetting;
use Illuminate\Support\Collection;

class EventRevenueReport
{
    public function __construct(private readonly EventRevenueCatalogue $catalogue, private readonly EventRevenueCosts $costs, private readonly StudioInvoiceRevenue $invoices) {}

    public function report(array $filters): array
    {
        $kind = $filters['kind'] ?? 'competition';
        $allocations = $this->media();
        $invoices = $kind === 'concert' ? $this->invoices->allocations() : ['events' => [], 'unallocated' => 0];
        $settings = EventRevenueSetting::query()->where('kind', $kind)->get()->keyBy('event_uuid');
        $rows = $this->catalogue->events($kind)->filter(function (array $event) use ($filters): bool {
            $date = $event['date']?->toDateString();

            return (! ($filters['date_from'] ?? null) || ($date && $date >= $filters['date_from']))
                && (! ($filters['date_to'] ?? null) || ($date && $date <= $filters['date_to']));
        })->map(function (array $event) use ($allocations, $invoices, $settings): array {
            $media = $allocations['events'][$event['kind'].':'.$event['uuid']] ?? ['photo' => 0, 'video' => 0, 'mixed' => 0, 'refunds' => 0];
            $invoice = $invoices['events'][$event['uuid']] ?? ['paid' => 0, 'unpaid' => 0, 'shared' => false];
            $costs = $this->costs->calculate($event, $settings->get($event['uuid']));
            $actual = $media['photo'] + $media['video'] + $media['mixed'] - $media['refunds'] + $invoice['paid'];
            $profit = $actual - $costs['crew'] - $costs['expenses'];

            return $event + $media + $costs + ['invoice_paid' => $invoice['paid'], 'invoice_unpaid' => $invoice['unpaid'], 'invoice_shared' => $invoice['shared'],
                'actual' => $actual, 'profit' => $profit, 'over_under' => $actual - $costs['target'],
                'over_under_percent' => $costs['target'] ? ($actual / $costs['target'] - 1) * 100 : null,
                'income_per_day' => (int) round($actual / $costs['days']), 'profit_per_day' => (int) round($profit / $costs['days']),
                'income_per_routine' => $costs['routines'] ? (int) round($actual / $costs['routines']) : null,
                'profit_per_routine' => $costs['routines'] ? (int) round($profit / $costs['routines']) : null];
        })->sortByDesc(fn ($row) => $row['date']?->toDateString() ?? '')->values();

        return ['kind' => $kind, 'rows' => $rows, 'unallocated_invoices' => $invoices['unallocated'], 'unallocated_media' => $allocations['unallocated'],
            'totals' => collect(['photo', 'video', 'mixed', 'refunds', 'invoice_paid', 'invoice_unpaid', 'actual', 'target', 'crew', 'expenses', 'profit'])->mapWithKeys(fn ($key) => [$key => (int) $rows->sum($key)])->all()];
    }

    private function media(): array
    {
        $financials = app(OrderFinancials::class);
        $rows = [];
        $unallocated = 0;
        $orders = Order::query()->where('metadata->source', 'customer_cart')->whereIn('status', ['paid', 'fulfilled', 'refunded'])->whereNotNull('paid_at')->with('items.mediaCollection.concert', 'refunds.items');
        $orders->chunkById(200, function (Collection $orders) use (&$rows, &$unallocated, $financials): void {
            foreach ($orders as $order) {
                $allocatedNet = 0;
                foreach ($order->items as $item) {
                    $reference = $financials->event($order, $item);
                    if (! $reference) {
                        continue;
                    }
                    [$kind, $uuid] = $reference;
                    $key = $kind.':'.$uuid;
                    $rows[$key] ??= ['photo' => 0, 'video' => 0, 'mixed' => 0, 'refunds' => 0];
                    $product = data_get($item->metadata, 'product', $item->item_type);
                    $category = match ($product) {
                        'photo', 'competition_photo', 'routine_photos', 'concert_photo' => 'photo',
                        'routine_video', 'competition_video', 'concert_video', 'video' => 'video',
                        default => 'mixed',
                    };
                    $rows[$key][$category] += $financials->cash($item);
                    $refund = $financials->refunds($order, collect([$item]));
                    $rows[$key]['refunds'] += $refund;
                    $allocatedNet += $financials->cash($item) - $refund;
                }
                $unallocated += $order->paymentAmount() - $financials->refunds($order) - $allocatedNet;
            }
        });

        return ['events' => $rows, 'unallocated' => $unallocated];
    }
}
