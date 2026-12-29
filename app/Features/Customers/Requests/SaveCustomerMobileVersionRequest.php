<?php

namespace App\Features\Customers\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveCustomerMobileVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'version' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'checksum_sha256' => ['required', 'string', 'size:44', 'regex:/\A[A-Za-z0-9+\/]{43}=\z/'],
            'size_bytes' => ['required', 'integer', 'min:1'],
            'complete' => ['required', 'accepted'],
        ];
    }
}
