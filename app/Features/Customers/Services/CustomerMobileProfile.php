<?php

namespace App\Features\Customers\Services;

use App\Features\Payments\Services\CustomerCredits;
use App\Models\User;

class CustomerMobileProfile
{
    public function __construct(private readonly CustomerMediaProfile $profile) {}

    public function page(User $user): array
    {
        $p = $this->profile->editor($user);

        return ['account_credit' => ['balance_amount' => max(0, app(CustomerCredits::class)->balance($user)), 'currency' => 'AUD'],
            'account' => ['uuid' => $user->uuid, 'first_name' => $user->first_name, 'last_name' => $user->last_name,
                'preferred_name' => $user->preferred_name, 'email' => $user->email, 'phone' => $p['profilePhone']],
            'email_preferences' => $p['emailPreferences'],
            'dancers' => $p['dancers']->map(fn ($d) => ['uuid' => $d->uuid, 'name' => $d->name, 'relationship' => $d->relationship, 'programme_names' => $d->programme_names])->all(),
            'studios' => $p['registeredStudios']->map(fn ($s) => ['uuid' => $s->uuid, 'name' => $s->name, 'logo_url' => $s->logoUrl(),
                'is_own' => in_array($s->id, $p['ownStudioIds']), 'access_verified' => in_array($s->id, $p['verifiedStudioIds']),
                'has_studio_hub' => in_array($s->id, $p['communicationStudioIds'])])->values()->all(),
            'studio_requests' => $p['studioRequests']->map(fn ($r) => ['uuid' => $r->uuid, 'name' => $r->name, 'location' => $r->location, 'status' => $r->status, 'review_note' => $r->review_note])->all()];
    }
}
