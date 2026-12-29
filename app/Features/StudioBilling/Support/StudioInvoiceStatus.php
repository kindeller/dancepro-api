<?php

namespace App\Features\StudioBilling\Support;

use App\Features\StudioBilling\Models\StudioInvoice;

class StudioInvoiceStatus
{
    public static function tags(StudioInvoice $invoice): array
    {
        if ($invoice->status !== 'issued') {
            return [['label' => ucfirst($invoice->status), 'tone' => 'neutral']];
        }
        if ($invoice->isPaid()) {
            return [['label' => 'Paid', 'tone' => 'success']];
        }
        if ($invoice->balanceCents() === 0) {
            return [['label' => 'No payment due', 'tone' => 'neutral']];
        }

        $tags = [];
        $overdue = $invoice->due_date?->lt(today()) ?? false;
        if ($overdue) {
            $tags[] = ['label' => 'Overdue', 'tone' => 'danger'];
        }
        if ($invoice->paidCents() > 0) {
            $tags[] = ['label' => 'Partial', 'tone' => 'warning'];
        } elseif (! $overdue) {
            $tags[] = ['label' => 'Pending', 'tone' => 'warning'];
        }
        if ($invoice->hasPendingPayment()) {
            $tags[] = ['label' => 'Payment processing', 'tone' => 'warning'];
        }

        return $tags;
    }
}
