<?php

namespace App\Features\Customers\Services;

use App\Features\Customers\Models\MediaAccessCodeFailure;
use App\Models\User;
use Closure;
use Illuminate\Validation\ValidationException;

class MediaCodeFailures
{
    public function attempt(User $user, string $field, string $code, array $context, Closure $action): mixed
    {
        try {
            return $action();
        } catch (ValidationException $exception) {
            if (array_key_exists($field, $exception->errors())) {
                $this->record($user, $code, $context + ['reason' => $exception->errors()[$field][0] ?? 'Code entry was unsuccessful.']);
            }
            throw $exception;
        }
    }

    public function record(?User $user, string $code, array $context): void
    {
        // Media-code diagnostics only. Never record login credentials, OTPs or support simulations.
        if (! $user || $user->anonymized_at || $user->merged_into_user_id || request()->attributes->has('support_session')) {
            return;
        }
        $code = trim($code);
        if ($code === '' || mb_strlen($code) > 64) {
            return;
        }
        MediaAccessCodeFailure::create($context + ['user_id' => $user->id, 'entered_code' => $code,
            'occurred_at' => now(), 'expires_at' => now()->addDays(90)]);
    }
}
