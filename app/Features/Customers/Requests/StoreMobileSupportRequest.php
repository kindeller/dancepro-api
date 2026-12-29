<?php

namespace App\Features\Customers\Requests;

class StoreMobileSupportRequest extends StoreCustomerSupportRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['order_id'], $rules['order_media_entitlement_id']);

        return $rules + ['order_uuid' => ['nullable', 'uuid'], 'entitlement_uuid' => ['nullable', 'uuid', 'required_if:type,download_reactivation']];
    }
}
