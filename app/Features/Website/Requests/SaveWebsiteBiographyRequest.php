<?php

namespace App\Features\Website\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveWebsiteBiographyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessAdmin() ?? false;
    }

    public function rules(): array
    {
        return ['action' => ['required', 'in:draft,publish,hide,link'], 'name' => ['required_unless:action,link', 'string', 'max:120'], 'role' => ['nullable', 'string', 'max:120'], 'body' => ['nullable', 'string', 'max:12000'], 'sort_order' => ['required_unless:action,link', 'integer', 'min:0', 'max:9999'], 'source_hash' => ['required', 'string', 'size:64'], 'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'], 'remove_image' => ['sometimes', 'boolean'], 'about_card' => ['required_if:action,link', 'nullable', 'string', 'size:64'], 'photo' => ['nullable', Rule::in(array_keys(config('website.crew_photos')))]];
    }
}
