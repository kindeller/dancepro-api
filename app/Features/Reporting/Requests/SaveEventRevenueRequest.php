<?php

namespace App\Features\Reporting\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveEventRevenueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageScheduling') ?? false;
    }

    public function rules(): array
    {
        return ['days' => ['nullable', 'numeric', 'min:0.25', 'max:365', 'decimal:0,2'],
            'target_per_day' => ['required', 'numeric', 'min:0', 'max:1000000', 'decimal:0,2'],
            'routines' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'crew_wages' => ['nullable', 'numeric', 'min:0', 'max:10000000', 'decimal:0,2']];
    }
}
