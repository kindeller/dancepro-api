<?php

namespace App\Features\Tracking\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveConcertVideoInclusionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageScheduling') && ! $this->route('schedulingEvent')->cancelled_at;
    }

    public function rules(): array
    {
        return [
            'keep_original_names' => ['sometimes', 'required', 'boolean'],
            'studio_files' => ['sometimes', 'array', 'max:500'],
            'studio_files.*' => ['array:name,prefix'],
            'studio_files.*.name' => ['nullable', 'string', 'max:220', 'not_regex:/[\\\\\/\x00-\x1F\x7F]/'],
            'studio_files.*.prefix' => ['nullable', 'string', 'max:20', 'regex:/^\d+[a-zA-Z]?\.?$/'],
            'batch_uuid' => ['required', 'uuid'], 'inclusions' => ['sometimes', 'array'], 'inclusions.*' => ['nullable', 'uuid']];
    }
}
