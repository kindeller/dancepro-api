<?php

namespace App\Features\Programmes\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CompleteAdminCompetitionVideoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageScheduling') ?? false;
    }

    public function rules(): array
    {
        return [];
    }
}
