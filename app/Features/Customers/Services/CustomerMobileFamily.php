<?php

namespace App\Features\Customers\Services;

use App\Features\Concerts\Models\Concert;
use App\Features\Concerts\Services\ConcertFamilyShares;
use App\Features\Families\Services\CustomerFamilies;
use App\Models\User;

class CustomerMobileFamily
{
    public function page(User $user): array
    {
        $page = app(CustomerFamilies::class)->page($user);

        return ['uuid' => $page['family']->uuid, 'is_manager' => $page['familyManager'],
            'capabilities' => ['can_add_member' => $page['familyManager'], 'can_invite' => $page['familyManager'], 'can_leave' => ! $page['familyManager']],
            'members' => $page['family']->members->sortBy(fn ($member) => [$member->user_id === $page['family']->manager_user_id ? 0 : 1, $member->id])->values()->map(fn ($member) => [
                'uuid' => $member->uuid, 'first_name' => $member->user?->first_name ?? $member->first_name, 'last_name' => $member->user_id ? $member->user?->last_name : $member->last_name,
                'email' => $member->user?->email ?? $member->email, 'status' => $member->status, 'is_dancer' => $member->is_dancer,
                'can_view_media' => $member->can_view_media, 'can_purchase' => $member->can_purchase,
                'is_self' => $member->user_id === $user->id,
                'capabilities' => [
                    'can_edit_identity' => $page['familyManager'] && ! $member->user_id,
                    'can_edit_permissions' => $page['familyManager'] && $member->user_id !== $user->id,
                    'can_edit_dancer' => $page['familyManager'],
                    'can_remove' => $page['familyManager'] && $member->user_id !== $user->id,
                    'can_invite' => $page['familyManager'] && $member->user_id !== $user->id && $member->status !== 'active' && (bool) $member->email && ($member->can_view_media || $member->can_purchase),
                ], 'dancer_uuid' => $member->dancer?->uuid,
                'programme_names' => $member->dancer?->programme_names ?? [], 'expires_at' => $member->expires_at?->toIso8601String()])->all()];
    }

    public function shares(User $user, Concert $concert): array
    {
        $page = app(ConcertFamilyShares::class)->ownerPage($user, $concert);

        return ['concert_uuid' => $concert->uuid, 'can_share' => $page['canShare'],
            'videos' => $page['assets']->map(fn ($asset) => ['uuid' => $asset->uuid, 'title' => $asset->display_name ?? $asset->original_filename])->all(),
            'shares' => $page['shares']->map(fn ($share) => [
                'uuid' => $share->uuid, 'recipient_name' => $share->recipient_name, 'recipient_email' => $share->recipient_email,
                'invitation_url' => route('concert-family.show', $share), 'expires_at' => $share->expires_at?->toIso8601String(),
                'invitation_expires_at' => $share->invitation_expires_at?->toIso8601String(), 'revoked_at' => $share->revoked_at?->toIso8601String(),
                'videos' => $share->videos->map(fn ($video) => ['asset_uuid' => $video->asset?->uuid, 'download_count' => $video->download_requests])->all()])->all()];
    }
}
