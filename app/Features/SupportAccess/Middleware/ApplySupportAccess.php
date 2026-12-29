<?php

namespace App\Features\SupportAccess\Middleware;

use App\Features\SupportAccess\Models\SupportSession;
use App\Features\SupportAccess\Services\SupportAccess;
use App\Features\SupportAccess\Services\SupportAccessRoutes;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ApplySupportAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->session()->has(SupportAccess::SESSION_KEY)) {
            return $next($request);
        }

        // The authenticated session always belongs to the administrator. Only this
        // request's effective user changes; no target login or remember cookie is issued.
        $actor = $request->user();
        $session = SupportSession::find($request->session()->get(SupportAccess::SESSION_KEY));
        $target = $session ? User::find($session->target_id) : null;
        if (! $actor?->canAccessAdmin() || ! $session || $session->actor_id !== $actor->id
            || $session->ended_at || $session->expires_at->isPast() || ! $target?->is_active
            || $target->merged_into_user_id || $target->anonymized_at) {
            app(SupportAccess::class)->end($request, 'expired_or_revoked');

            return redirect()->route($actor?->canAccessAdmin() ? 'admin.customers.index' : 'login')
                ->with('status', 'Support access has ended. No further action was taken.');
        }
        if ($request->routeIs('support-access.destroy')) {
            return $next($request);
        }

        $request->attributes->set('support_session', $session);
        $request->attributes->set('support_actor', $actor);
        Auth::guard('web')->setUser($target);
        try {
            if (! app(SupportAccessRoutes::class)->allows($request, $target)) {
                $this->record($request, $session, 403);

                return $request->expectsJson()
                    ? response()->json(['message' => 'This action is unavailable during support access. Return to admin to continue.'], 403)
                    : response()->view('support-access.blocked', [], 403)->header('Cache-Control', 'private, no-store');
            }
            $audit = ! $request->isMethodSafe() ? $this->record($request, $session) : null;
            try {
                $response = $next($request);
                if ($audit) {
                    DB::table('support_session_actions')->where('id', $audit)->update(['response_status' => $response->getStatusCode()]);
                }
            } catch (Throwable $exception) {
                if ($audit) {
                    $status = $exception instanceof ValidationException ? 422
                        : ($exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500);
                    DB::table('support_session_actions')->where('id', $audit)->update(['response_status' => $status]);
                }
                throw $exception;
            }

            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        } finally {
            // AuthenticateSession must see the real actor when it stores its hash.
            Auth::guard('web')->setUser($actor);
        }
    }

    private function record(Request $request, SupportSession $session, ?int $status = null): int
    {
        return DB::table('support_session_actions')->insertGetId([
            'support_session_id' => $session->id,
            'method' => $request->method(),
            'route' => $request->route()?->getName() ?? 'unnamed',
            'resources' => json_encode(collect($request->route()?->parameters() ?? [])
                ->except(['token', 'hash', 'code'])->map(fn ($value) => is_object($value) ? $value->getRouteKey() : $value)->all()),
            'response_status' => $status,
            'created_at' => now(),
        ]);
    }
}
