<?php

namespace App\Features\Tracking\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SendCompetitionMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manageScheduling');
    }

    public function rules(): array
    {
        return ['digest' => ['required', 'string', 'size:64'], 'spiel' => ['required', 'string', 'max:3000']];
    }
}
