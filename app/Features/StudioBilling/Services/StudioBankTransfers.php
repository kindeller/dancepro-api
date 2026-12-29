<?php

namespace App\Features\StudioBilling\Services;

use App\Features\StudioBilling\Models\StudioInvoice;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class StudioBankTransfers
{
    public function __construct(private readonly StudioInvoices $invoices) {}

    public function report(StudioInvoice $invoice, User $actor, array $input): void
    {
        $this->invoices->locked($invoice, function ($invoice) use ($actor, $input) {
            if ($invoice->is_test || $invoice->status !== 'issued' || $invoice->balanceCents() <= 0 || $invoice->hasPendingPayment()) {
                throw ValidationException::withMessages(['invoice' => 'Resolve the current payment status before reporting a transfer. Do not pay again while a card payment is pending.']);
            }
            if ($input['action'] === 'cancel') {
                if ($invoice->hasReportedBankTransfer()) {
                    $this->invoices->audit($invoice, $actor, 'bank_transfer_cancelled');
                }

                return;
            }
            if ($invoice->hasReportedBankTransfer()) {
                return;
            }
            if (empty($invoice->issuer['bank_account']) || (int) $input['balance_cents'] !== $invoice->balanceCents()) {
                throw ValidationException::withMessages(['invoice' => 'The invoice balance or payment details changed. Reload before reporting a transfer.']);
            }
            $this->invoices->audit($invoice, $actor, 'bank_transfer_reported', ['amount_cents' => $invoice->balanceCents(), 'previous_paid_cents' => $invoice->paidCents()]);
        });
    }
}
