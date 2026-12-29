<?php

namespace App\Features\StudioBilling\Actions;

use App\Features\StudioBilling\Models\StudioBillingSetting;
use App\Features\StudioBilling\Models\StudioInvoice;
use App\Features\StudioBilling\Services\StudioInvoices;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CorrectBankAccountName
{
    public function execute(string $name, ?User $actor = null): void
    {
        DB::transaction(function () use ($name, $actor) {
            $settings = StudioBillingSetting::query()->lockForUpdate()->first();
            if (! $settings) {
                return;
            }
            // bank_name is the legacy field labelled Bank account name in settings.
            $settings->update(['bank_name' => $name]);
            StudioInvoice::where('status', 'issued')->where('issuer->bank_bsb', $settings->bank_bsb)
                ->where('issuer->bank_account', $settings->bank_account)->lockForUpdate()->get()->each(function ($invoice) use ($name, $actor) {
                    if ($invoice->balanceCents() > 0 && ($invoice->issuer['bank_name'] ?? null) !== $name) {
                        $before = $invoice->issuer['bank_name'] ?? null;
                        $invoice->update(['issuer' => [...$invoice->issuer, 'bank_name' => $name]]);
                        app(StudioInvoices::class)->audit($invoice, $actor, 'bank_account_name_corrected', ['before' => $before, 'after' => $name]);
                    }
                });
        });
    }
}
