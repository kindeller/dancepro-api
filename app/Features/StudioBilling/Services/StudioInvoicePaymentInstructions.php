<?php

namespace App\Features\StudioBilling\Services;

use App\Features\StudioBilling\Models\StudioInvoice;

class StudioInvoicePaymentInstructions
{
    public function fields(StudioInvoice $invoice): array
    {
        return [
            'Amount due (AUD)' => number_format($invoice->balanceCents() / 100, 2, '.', ''),
            'Account name' => $invoice->issuer['bank_name'] ?? '',
            'BSB' => preg_replace('/\D/', '', (string) ($invoice->issuer['bank_bsb'] ?? '')),
            'Account number' => preg_replace('/\D/', '', (string) ($invoice->issuer['bank_account'] ?? '')),
            'Payment reference' => $invoice->number(),
        ];
    }

    public function email(StudioInvoice $invoice): string
    {
        if ($invoice->is_test) {
            return 'This is a test invoice. Do not transfer real money.';
        }
        if ($invoice->hasPendingPayment() || $invoice->hasReportedBankTransfer()) {
            return 'Your payment is awaiting confirmation. Do not pay again; check its status in Studio Hub.';
        }
        if (! $invoice->balanceCents() || empty($invoice->issuer['bank_account'])) {
            return '';
        }

        return "**Pay by bank transfer (preferred)**\n\n"
            .collect($this->fields($invoice))->map(fn ($value, $label) => $label.': '.str_replace(['*', '[', ']', '`'], '', $value))->implode("\n")
            ."\n\nUse the exact invoice number as the payment reference. Payment appears after it has been received and recorded. Card payment is also available on the invoice when enabled.";
    }
}
