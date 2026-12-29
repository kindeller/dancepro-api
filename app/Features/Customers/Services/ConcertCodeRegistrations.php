<?php

namespace App\Features\Customers\Services;

use App\Features\Concerts\Models\ConcertAccessGrant;
use App\Features\Concerts\Models\ConcertCodeGroup;
use App\Features\Customers\Models\CustomerConcertCodeRegistration;
use App\Features\Families\Services\FamilyGalleryAccess;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ConcertCodeRegistrations
{
    public function record(User $user, int $studioId, string $code): void
    {
        DB::transaction(function () use ($user, $studioId, $code): void {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $code = strtoupper(trim($code));
            $registered = CustomerConcertCodeRegistration::where('user_id', $user->id)->where('studio_id', $studioId)->get();
            if (! $registered->contains(fn ($record) => Hash::check($code, $record->code_hash))) {
                CustomerConcertCodeRegistration::create(['user_id' => $user->id, 'studio_id' => $studioId, 'code_hash' => Hash::make($code)]);
            }
            request()->attributes->remove('concert_code_sync.'.$user->id);
        });
    }

    public function sync(User $user): void
    {
        $key = 'concert_code_sync.'.$user->id;
        if (request()->attributes->has($key) || request()->attributes->has('support_session') || ! $user->canAccessCustomer()
            || ! $user->is_active || ! $user->hasVerifiedEmail()) {
            return;
        }
        request()->attributes->set($key, true);
        $studioIds = app(FamilyGalleryAccess::class)->studios($user)->whereNotNull('access_verified_at')
            ->whereHas('studio', fn ($query) => $query->where('status', 'active'))->pluck('studio_id');
        if ($studioIds->isEmpty()) {
            return;
        }
        DB::transaction(function () use ($user, $studioIds, $key): void {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $this->backfill($user, $studioIds->all());
            request()->attributes->set($key, true);
            $registrations = CustomerConcertCodeRegistration::where('user_id', $user->id)->whereIn('studio_id', $studioIds)
                ->whereNull('revoked_at')->get()->groupBy('studio_id');
            if ($registrations->isEmpty()) {
                return;
            }
            $groups = ConcertCodeGroup::whereIn('studio_id', $registrations->keys())->whereNotNull('released_at')
                ->with('studio', 'concerts.bookingItem')->get();
            foreach ($groups as $group) {
                if (! $group->downloadEndsAt()?->isFuture()) {
                    continue;
                }
                $concert = $group->concerts->first();
                $code = $concert ? app(StudioHubLoginCodes::class)->video($concert, $group->studio)['value'] ?? null : null;
                if (! $code || ! $registrations->get($group->studio_id)->contains(fn ($registration) => Hash::check(strtoupper(trim($code)), $registration->code_hash))) {
                    continue;
                }
                foreach ($group->concerts as $concert) {
                    if (! $concert->isPubliclyAvailable() || $concert->bookingItem?->cancelled_at || $concert->bookingItem?->schedulingEvent?->cancelled_at
                        || ConcertAccessGrant::withTrashed()->where('user_id', $user->id)->where('concert_id', $concert->id)->where('source', 'password')->exists()) {
                        continue;
                    }
                    $end = $concert->availabilityEndsAt() ? $group->downloadEndsAt()->min($concert->availabilityEndsAt()) : $group->downloadEndsAt();
                    $grant = new ConcertAccessGrant(['user_id' => $user->id, 'concert_id' => $concert->id, 'email' => $user->email,
                        'source' => 'password', 'status' => 'active', 'claimed_at' => now(), 'expires_at' => $end,
                        'metadata' => ['code_registration' => true, 'code_fingerprint' => hash('sha256', $group->code_hash)]]);
                    $grant->concert_code_group_id = $group->id;
                    $grant->save();
                }
            }
        });
    }

    private function backfill(User $user, array $studioIds): void
    {
        $grants = ConcertAccessGrant::where('user_id', $user->id)->where('source', 'password')->whereNull('revoked_at')
            ->whereIn('status', ['active', 'claimed'])->whereNull('metadata->code_registered')->whereHas('concert', fn ($query) => $query->whereIn('studio_id', $studioIds))
            ->with('concert.studio', 'codeGroup.changes')->get();
        foreach ($grants as $grant) {
            $concert = $grant->concert;
            $group = $grant->codeGroup;
            if ($group) {
                if ($concert->concert_code_group_id !== $group->id) {
                    continue;
                }
                // Older records have no code fingerprint. Do not infer a later replacement code.
                if ($group->changes->contains(fn ($change) => $change->action === 'code_changed' && $change->created_at->gte($grant->created_at))) {
                    continue;
                }
                $code = app(StudioHubLoginCodes::class)->video($concert, $concert->studio)['value'] ?? null;
            } else {
                if ($concert->concert_code_group_id || ($grant->metadata['code_fingerprint'] ?? null) !== hash('sha256', $concert->access_password_hash ?? '')) {
                    continue;
                }
                $code = app(StudioHubLoginCodes::class)->video($concert, $concert->studio)['value'] ?? null;
            }
            if ($code) {
                $this->record($user, $concert->studio_id, $code);
                $grant->update(['metadata' => [...($grant->metadata ?? []), 'code_registered' => true]]);
            }
        }
    }
}
