<?php

namespace App\Features\Programmes\Requests;

use Illuminate\Validation\Rule;

class FinishPhotoUploadsRequest extends ProgrammeUploadRequest
{
    public function rules(): array
    {
        return [
            'plan_uuid' => ['required', 'uuid'],
            'crew_uuid' => ['sometimes', 'nullable', 'uuid'],
            'role_uuid' => ['required', 'uuid'],
            'section_uuid' => ['sometimes', 'required', 'uuid'],
            'file_uuids' => ['required_with:section_uuid', Rule::prohibitedIf(! $this->filled('section_uuid')), 'array', 'list', 'min:1', 'max:10000'],
            'file_uuids.*' => ['required', 'uuid', 'distinct:ignore_case'],
        ];
    }
}
