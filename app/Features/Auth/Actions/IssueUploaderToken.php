<?php

namespace App\Features\Auth\Actions;

use App\Features\Auth\Support\TokenAbility;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\NewAccessToken;

class IssueUploaderToken
{
    public function execute(string $email, string $password): NewAccessToken
    {
        $user = User::query()->where('email', $email)->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw new AuthenticationException;
        }

        abort_unless($user->canAccessCrew(), 403);

        $user->forceFill(['last_login_at' => now(), 'last_seen_at' => now()])->save();

        return $user->createToken(
            'DancePro Mac Uploader',
            [TokenAbility::MacUploader->value],
            now()->addMinutes((int) config('sanctum.expiration')),
        );
    }
}
