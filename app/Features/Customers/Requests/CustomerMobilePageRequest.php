<?php

namespace App\Features\Customers\Requests;

class CustomerMobilePageRequest extends CustomerCompetitionsRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'q' => ['nullable', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'filter' => ['nullable', 'in:all,dancers,studios'],
            'items_page' => ['nullable', 'integer', 'min:1'],
            'downloads_page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
