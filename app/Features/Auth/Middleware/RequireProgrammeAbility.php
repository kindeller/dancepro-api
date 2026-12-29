<?php

namespace App\Features\Auth\Middleware;

use App\Features\Auth\Support\TokenAbility;
use App\Shared\Middleware\RequireExplicitTokenAbility;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireProgrammeAbility
{
    public function __construct(private readonly RequireExplicitTokenAbility $staff) {}

    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $user = $request->user();
        if (! in_array(TokenAbility::MacUploader->value, $user?->currentAccessToken()?->abilities ?? [], true)) {
            return $this->staff->handle($request, $next, $ability);
        }

        // A private app can still call a public API. Recheck membership on every request.
        abort_unless($user->canAccessCrew(), 403);

        return $next($request);
    }
}
