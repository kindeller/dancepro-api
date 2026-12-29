<?php

namespace App\Features\Customers\Requests;

class AcceptMobileFamilyInvitationRequest extends CustomerCompetitionsRequest
{
    public function rules(): array
    {
        return ['token' => ['required', 'string', 'size:64']];
    }
}
