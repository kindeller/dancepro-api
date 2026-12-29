<?php

namespace App\Features\Customers\Services;

use App\Features\Concerts\Models\Concert;
use App\Features\Concerts\Models\ConcertAccessGrant;
use App\Features\Concerts\Services\ConcertDirectorReviews;
use App\Features\Concerts\Support\ConcertAccessGrantSource;
use App\Features\Customers\Models\CustomerStudio;
use App\Features\Studios\Models\Studio;
use App\Features\Studios\Models\StudioAccountAccess;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class StudioHubConcertMedia
{
    public function eligible(User $user, Studio $studio): bool
    {
        if (! $user->is_active || ! $user->canAccessCustomer() || ! $user->hasVerifiedEmail() || $studio->status->value !== 'active') {
            return false;
        }
        $access = StudioAccountAccess::where('studio_id', $studio->id)
            ->where(fn ($query) => $query->where('user_id', $user->id)->orWhereRaw('lower(email) = ?', [mb_strtolower($user->email)]))->first();
        if ($access) {
            return $access->status === 'active' && (! $access->user_id || $access->user_id === $user->id);
        }

        return CustomerStudio::where('user_id', $user->id)->where('studio_id', $studio->id)->whereNotNull('access_verified_at')->exists()
            && app(StudioCommunicationHistory::class)->contactEmails($studio)->contains(mb_strtolower(trim($user->email)));
    }

    public function sync(User $user): void
    {
        if (request()->attributes->has('support_session') || ! $user->is_active || ! $user->canAccessCustomer() || ! $user->hasVerifiedEmail()) {
            return;
        }
        $ids = StudioAccountAccess::where('status', 'active')
            ->where(fn ($query) => $query->where('user_id', $user->id)->orWhereRaw('lower(email) = ?', [mb_strtolower($user->email)]))->pluck('studio_id')
            ->merge(CustomerStudio::where('user_id', $user->id)->whereNotNull('access_verified_at')->pluck('studio_id'))->unique();
        $studios = Studio::whereIn('id', $ids)->with('contacts', 'accountAccesses')->get()->filter(fn ($studio) => $this->eligible($user, $studio));
        if ($studios->isEmpty()) {
            return;
        }
        $concerts = Concert::whereIn('studio_id', $studios->pluck('id'))->where('status', 'published')->where('is_enabled', true)
            ->with('bookingItem.schedulingEvent', 'codeGroup', 'studio')->get()->filter(function ($concert): bool {
                $event = $concert->bookingItem?->schedulingEvent;

                return $event && ! $event->cancelled_at && $concert->isPubliclyAvailable() && app(ConcertDirectorReviews::class)->page($event)['released']
                    && (! $concert->codeGroup || $concert->codeGroup->downloadEndsAt()?->isFuture());
            });
        if ($concerts->isEmpty()) {
            return;
        }
        DB::transaction(function () use ($user, $concerts): void {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            foreach ($concerts as $concert) {
                // Revoked, expired or deleted automatic grants must not be recreated on page load.
                if (ConcertAccessGrant::withTrashed()->where('user_id', $user->id)->where('concert_id', $concert->id)
                    ->where('source', ConcertAccessGrantSource::StudioHub->value)->exists()) {
                    continue;
                }
                $end = $concert->codeGroup?->downloadEndsAt();
                if ($concert->availabilityEndsAt()) {
                    $end = $end ? $end->min($concert->availabilityEndsAt()) : $concert->availabilityEndsAt();
                }
                $grant = new ConcertAccessGrant(['concert_id' => $concert->id, 'user_id' => $user->id, 'email' => $user->email,
                    'source' => ConcertAccessGrantSource::StudioHub->value, 'status' => 'active', 'claimed_at' => now(),
                    'expires_at' => $end, 'metadata' => ['studio_uuid' => $concert->studio->uuid, 'automatic' => true]]);
                $grant->concert_code_group_id = $concert->concert_code_group_id;
                $grant->save();
            }
        });
    }

    public function matches(ConcertAccessGrant $grant, Concert $concert): bool
    {
        return ! $concert->bookingItem?->schedulingEvent?->cancelled_at
            && $grant->concert_id === $concert->id && $grant->user && $concert->studio && $this->eligible($grant->user, $concert->studio)
            && ($concert->concert_code_group_id === null || ($grant->concert_code_group_id === $concert->concert_code_group_id
                && $concert->codeGroup?->released_at && $concert->codeGroup->downloadEndsAt()?->isFuture()));
    }
}
