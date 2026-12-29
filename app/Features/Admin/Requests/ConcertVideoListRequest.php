<?php

namespace App\Features\Admin\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ConcertVideoListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageConcerts') ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'studio' => ['nullable', 'uuid'],
            'upload' => ['nullable', 'in:waiting,started,complete,missing'],
        ];
    }
}
