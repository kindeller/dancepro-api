<?php

namespace App\Features\Reporting\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AddEventRevenueExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageScheduling') ?? false;
    }

    public function rules(): array
    {
        return ['category' => ['required', Rule::in(['accommodation', 'travel', 'equipment', 'other'])],
            'description' => ['required', 'string', 'max:255'], 'expense_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:10000000', 'decimal:0,2']];
    }
}
