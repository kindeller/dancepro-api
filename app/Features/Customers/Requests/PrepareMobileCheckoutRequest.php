<?php

namespace App\Features\Customers\Requests;

use App\Features\Payments\Requests\PrepareCustomerCheckoutRequest;

class PrepareMobileCheckoutRequest extends PrepareCustomerCheckoutRequest
{
    public function rules(): array
    {
        return ['cart_groups' => ['required', 'array', 'min:1', 'max:100']] + parent::rules();
    }
}
