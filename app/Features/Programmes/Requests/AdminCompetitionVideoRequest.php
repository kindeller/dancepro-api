<?php

namespace App\Features\Programmes\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminCompetitionVideoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'day' => ['nullable', 'uuid'], 'section' => ['nullable', 'uuid'],
            'state' => ['nullable', Rule::in(['all', 'attention', 'available', 'held'])],
        ];
    }
}
