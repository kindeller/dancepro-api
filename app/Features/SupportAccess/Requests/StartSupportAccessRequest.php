<?php

namespace App\Features\SupportAccess\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StartSupportAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessAdmin() && ! $this->session()->has('support_access_id');
    }

    public function rules(): array
    {
        return ['reason' => [config('security.support_access.require_reason') ? 'required' : 'nullable', 'string', 'min:3', 'max:500']];
    }
}
