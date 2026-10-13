<?php

namespace App\Shared\Uploads\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DirectUploadPartsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_active;
    }

    public function rules(): array
    {
        return [
            'parts' => ['required', 'array', 'min:1', 'max:128'],
            'parts.*.part_number' => ['required', 'integer', 'min:1', 'max:128', 'distinct'],
            'parts.*.checksum_crc64nvme' => ['required', 'regex:/^[A-Za-z0-9+\/]{11}=$/'],
            'parts.*.etag' => [$this->routeIs('direct-uploads.complete') ? 'required' : 'nullable', 'string', 'max:255'],
        ];
    }
}
