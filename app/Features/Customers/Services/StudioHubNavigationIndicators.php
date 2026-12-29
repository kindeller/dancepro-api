<?php

namespace App\Features\Customers\Services;

use App\Features\Studios\Models\StudioAccountAccess;
use App\Models\User;

class StudioHubNavigationIndicators
{
    public function __construct(private readonly StudioCommunicationHistory $history) {}

    public function count(User $user): int
    {
        if (! $user->canAccessCustomer() || ! $user->hasVerifiedEmail()) {
            return 0;
        }

        $key = 'studio_hub_navigation.'.$user->id;
        if (! request()->attributes->has($key)) {
            $accesses = StudioAccountAccess::query()->with('studio')->where('status', 'active')
                ->whereRaw('lower(email) = ?', [mb_strtolower($user->email)])->get();
            $count = $accesses->pluck('studio')->filter()->unique('id')->sum(
                fn ($studio): int => array_sum($this->history->notificationCounts($user, $studio))
            );
            request()->attributes->set($key, $count);
        }

        return request()->attributes->get($key);
    }
}
