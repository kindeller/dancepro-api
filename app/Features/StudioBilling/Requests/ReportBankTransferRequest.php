<?php

namespace App\Features\StudioBilling\Requests;

use App\Features\StudioBilling\Services\StudioInvoiceAccess;
use Illuminate\Foundation\Http\FormRequest;

class ReportBankTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        app(StudioInvoiceAccess::class)->invoice($this->user(), $this->route('studio'), $this->route('studioInvoice'));

        return true;
    }

    public function rules(): array
    {
        return ['action' => ['required', 'in:report,cancel'], 'balance_cents' => ['required_if:action,report', 'integer', 'min:1']];
    }
}
