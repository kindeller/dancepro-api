<?php

namespace App\Features\Programmes\Requests;

class PreparePhotoPackageRequest extends ProgrammeUploadRequest
{
    public function rules(): array
    {
        return [
            'schema_version' => ['required', 'integer', 'in:1'],
            'profile' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'original_sha256' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'original_byte_count' => ['required', 'integer', 'min:4', 'max:536870912'],
            'variants' => ['required', 'array', 'list', 'min:2', 'max:3'],
            'variants.*' => ['required', 'array:kind,byte_count,sha256,width,height'],
            'variants.*.kind' => ['required', 'in:preview,thumbnail,cover', 'distinct'],
            'variants.*.byte_count' => ['required', 'integer', 'min:4', 'max:8388608'],
            'variants.*.sha256' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'variants.*.width' => ['required', 'integer', 'min:1', 'max:1600'],
            'variants.*.height' => ['required', 'integer', 'min:1', 'max:1600'],
        ];
    }
}
