<?php

namespace App\Features\Auth\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmTwoFactorSetupRequest extends FormRequest
{
    protected $redirectRoute = 'account.security';

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => str_replace(' ', '', $this->input('code'))]);
        }
    }

    public function authorize(): bool
    {
        return $this->user() !== null && config('security.two_factor.enabled');
    }

    public function rules(): array
    {
        return ['code' => ['required', 'digits:6']];
    }
}
