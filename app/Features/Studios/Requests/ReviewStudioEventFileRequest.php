<?php

namespace App\Features\Studios\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReviewStudioEventFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageScheduling') ?? false;
    }

    public function rules(): array
    {
        return ['status' => ['required', 'in:approved,needs_attention,withdrawn'], 'review_note' => ['required_if:status,withdrawn', 'nullable', 'string', 'max:2000']];
    }
}
