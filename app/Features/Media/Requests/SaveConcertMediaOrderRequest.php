<?php

namespace App\Features\Media\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveConcertMediaOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('collection'));
    }

    public function rules(): array
    {
        return [
            'mode' => ['required', 'in:alphabetical,manual'],
            'assets' => ['exclude_unless:mode,manual', 'required', 'array', 'list'],
            'assets.*' => ['required', 'uuid', 'distinct'],
        ];
    }
}
