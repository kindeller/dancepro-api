<?php

namespace App\Features\Customers\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SeenRecommendedRoutinesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessCustomer() ?? false;
    }

    public function rules(): array
    {
        return ['routines' => ['required', 'array', 'min:1', 'max:100'], 'routines.*' => ['required', 'uuid', 'distinct']];
    }
}
