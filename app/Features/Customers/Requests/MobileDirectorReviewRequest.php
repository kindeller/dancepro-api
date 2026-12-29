<?php

namespace App\Features\Customers\Requests;

use App\Features\Concerts\Requests\DirectorReviewRequest;

class MobileDirectorReviewRequest extends DirectorReviewRequest
{
    public function rules(): array
    {
        if ($this->isMethod('GET')) {
            return [];
        }

        return ['revision' => ['required', 'integer', 'min:0'], 'batch_uuid' => ['required', 'uuid'],
            'feedback' => [$this->routeIs('api.v1.customer.studio-review.feedback') ? 'required' : 'nullable', 'string', 'max:8000'],
            'confirm_release' => [$this->routeIs('api.v1.customer.studio-review.release') ? 'required' : 'sometimes', 'accepted']];
    }
}
