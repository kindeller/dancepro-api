<?php

namespace App\Shared\Uploads\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StartDirectUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_active;
    }

    public function rules(): array
    {
        return [
            'purpose' => ['required', 'in:studio,internal,customer'],
            'event_uuid' => ['required_if:purpose,studio', 'nullable', 'uuid'],
            'kind' => ['required_if:purpose,studio', 'nullable', 'in:programme,studio_video'],
            'replace_uuid' => ['nullable', 'uuid'],
            'target_path' => ['required_if:purpose,internal,customer', 'nullable', 'string', 'max:2048', 'starts_with:/'],
            'target_method' => ['required_if:purpose,internal,customer', 'nullable', 'in:POST,PUT,PATCH'],
            'field' => ['required_if:purpose,internal,customer', 'nullable', 'regex:/^[a-zA-Z][a-zA-Z0-9_.]{0,100}$/'],
            'original_name' => ['required', 'string', 'max:255'],
            'content_type' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9.+-]+\/[a-zA-Z0-9.+-]+$/'],
            'size_bytes' => ['required', 'integer', 'min:1', 'max:2147483648'],
            'checksum' => ['required', 'regex:/^[A-Za-z0-9+\/]{11}=$/'],
        ];
    }
}
