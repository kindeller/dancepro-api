<?php

namespace App\Features\Admin\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateConcertVideoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageConcerts') ?? false;
    }

    public function rules(): array
    {
        if ($this->route('asset')) {
            return [
                'display_name' => ['required', 'string', 'max:255'],
                'sort_order' => ['required', 'integer', 'between:0,65535'],
                'is_visible' => ['sometimes', 'boolean'],
            ];
        }

        return [
            'available_from' => ['present', 'nullable', 'date'],
            'available_until' => ['present', 'nullable', 'date', ...($this->filled('available_from') ? ['after:available_from'] : [])],
        ];
    }
}
