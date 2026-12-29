<?php

use App\Features\Auth\Middleware\RequireActiveCrewApiAccess;
use App\Features\Auth\Middleware\RequireAdminAccess;
use App\Features\Auth\Middleware\RequireCurrentCrewOnboarding;
use App\Features\Auth\Middleware\RequireIdempotencyKey;
use App\Features\Auth\Middleware\RequireProgrammeAbility;
use App\Features\Auth\Middleware\RequireTwoFactorAuthentication;
use App\Features\Crew\Middleware\RequireCompletedCrewOnboarding;
use App\Features\Crew\Middleware\RequireCrewAccess;
use App\Features\Customers\Middleware\RequireCustomerMobileAccess;
use App\Features\Customers\Middleware\RequireCustomerOnboarding;
use App\Features\SupportAccess\Middleware\ApplySupportAccess;
use App\Shared\Middleware\AddSecurityHeaders;
use App\Shared\Middleware\RequireExplicitTokenAbility;
use App\Shared\Responses\ApiResponse;
use App\Shared\Uploads\Middleware\ResolveDirectUploadReferences;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Session\Middleware\AuthenticatesSessions;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use League\Flysystem\UnableToWriteFile;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->append(AddSecurityHeaders::class);
        $middleware->appendToGroup('web', AuthenticateSession::class);
        $middleware->appendToGroup('web', ApplySupportAccess::class);
        $middleware->appendToPriorityList(AuthenticatesSessions::class, ApplySupportAccess::class);
        $middleware->appendToGroup('web', ResolveDirectUploadReferences::class);
        $middleware->alias([
            'admin.required' => RequireAdminAccess::class,
            'api.crew.active' => RequireActiveCrewApiAccess::class,
            'api.crew.onboarded' => RequireCurrentCrewOnboarding::class,
            'api.idempotency' => RequireIdempotencyKey::class,
            'abilities' => CheckAbilities::class,
            'two-factor.required' => RequireTwoFactorAuthentication::class,
            'crew.required' => RequireCrewAccess::class,
            'crew.onboarded' => RequireCompletedCrewOnboarding::class,
            'customer.onboarded' => RequireCustomerOnboarding::class,
            'api.customer.onboarded' => RequireCustomerMobileAccess::class,
            'programme.ability' => RequireProgrammeAbility::class,
            'token.ability' => RequireExplicitTokenAbility::class,
        ]);
        $middleware->encryptCookies(except: [
            'CloudFront-Policy',
            'CloudFront-Signature',
            'CloudFront-Key-Pair-Id',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['login_code', 'concert_code', 'studio_gallery_code', 'studio_code', 'gallery_code']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error(
                message: 'The given data was invalid.',
                errors: $exception->errors(),
                status: $exception->status,
            );
        });

        $exceptions->render(function (UnauthorizedHttpException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error('Unauthenticated.', status: 401);
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error('Unauthenticated.', status: 401);
        });

        $exceptions->render(function (AccessDeniedHttpException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error('Unauthorised.', status: 403);
        });

        $exceptions->render(function (AuthorizationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error('Unauthorised.', status: 403);
        });

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error('Resource not found.', status: 404);
        });

        $exceptions->render(function (ModelNotFoundException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error('Resource not found.', status: 404);
        });

        $exceptions->render(function (UnableToWriteFile $exception, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error(
                    'File storage is temporarily unavailable. Please try again.',
                    status: 503,
                );
            }

            if (! $request->isMethodSafe()) {
                return back()
                    ->withInput($request->except([
                        'password', 'password_confirmation', 'current_password',
                        'login_code', 'concert_code', 'studio_gallery_code',
                        'studio_code', 'gallery_code', 'payment_method_nonce',
                    ]))
                    ->withErrors(['file' => 'The file could not be saved. Please try again.']);
            }

            return null;
        });
    })->create();
