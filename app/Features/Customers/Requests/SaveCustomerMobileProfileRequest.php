<?php

namespace App\Features\Customers\Requests;

class SaveCustomerMobileProfileRequest extends SaveCustomerMediaProfileRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['current_password'] = array_map(fn ($rule) => $rule === 'current_password:web' ? 'current_password:sanctum' : $rule, $rules['current_password']);

        return $rules;
    }
}
