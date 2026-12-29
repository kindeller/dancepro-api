<?php

namespace App\Features\SupportAccess\Services;

use App\Features\SupportAccess\Models\SupportSession;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class SupportAccess
{
    public const SESSION_KEY = 'support_access_id';

    public function history(User $account): Collection
    {
        return SupportSession::where('target_id', $account->id)->with(['actor', 'actions' => fn ($query) => $query->latest('id')])->latest()->limit(10)->get();
    }

    public function start(Request $request, User $target, string $reason): void
    {
        abort_unless($request->user()?->canAccessAdmin(), 403);
        abort_if($request->session()->has(self::SESSION_KEY), 403, 'End the current support session first.');
        abort_unless($target->is_active && ! $target->merged_into_user_id && ! $target->anonymized_at, 422, 'This account is not active.');
        abort_if($request->user()->is($target), 422, 'You are already signed in to this account.');

        $session = SupportSession::create([
            'actor_id' => $request->user()->id,
            'target_id' => $target->id,
            'reason' => $reason,
            'expires_at' => now()->addMinutes(30),
        ]);
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, $session->id);
    }

    public function end(Request $request, string $reason = 'returned_to_admin'): void
    {
        SupportSession::whereKey($request->session()->get(self::SESSION_KEY))
            ->where('actor_id', $request->user()?->id)->whereNull('ended_at')
            ->update(['ended_at' => now(), 'end_reason' => $reason]);
        $request->session()->forget(self::SESSION_KEY);
        $request->session()->regenerate();
    }
}
