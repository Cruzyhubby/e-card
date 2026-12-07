<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\AuthenticateApiClient;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Only trust forwarded headers when we actually sit behind a proxy.
        // Render sets RENDER=true automatically; other hosts set TRUSTED_PROXIES.
        // Trusting every peer unconditionally lets a direct client spoof its IP.
        $trustedProxies = env('TRUSTED_PROXIES');
        if ($trustedProxies === null || trim((string) $trustedProxies) === '') {
            $trustedProxies = filter_var(env('RENDER', false), FILTER_VALIDATE_BOOLEAN) ? '*' : null;
        }
        if ($trustedProxies !== null && $trustedProxies !== '') {
            $middleware->trustProxies(at: $trustedProxies);
        }
        $middleware->append(AssignRequestId::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->statefulApi();
        $middleware->api(prepend: [ForceJsonResponse::class]);

        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
            'account.active' => EnsureActiveAccount::class,
            'api.key' => AuthenticateApiClient::class,
            'password.changed' => EnsurePasswordChanged::class,
            'super-admin' => EnsureSuperAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Not found.'], 404);
            }

            return null;
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return null;
        });

        // Unexpected failures on the API must not leak internals. HTTP-shaped
        // exceptions keep their status and message; everything else collapses
        // to a generic 500 that can be correlated through X-Request-Id.
        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api/*') || config('app.debug')) {
                return null;
            }

            if ($exception instanceof ValidationException
                || $exception instanceof AuthenticationException
                || $exception instanceof HttpResponseException
                || $exception instanceof HttpExceptionInterface) {
                return null;
            }

            return response()->json([
                'message' => 'Server error.',
                'request_id' => $request->attributes->get('request_id'),
            ], 500);
        });

        // Error responses bypass the AssignRequestId middleware's return path.
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            $requestId = $request->attributes->get('request_id');

            if (is_string($requestId) && $requestId !== '') {
                $response->headers->set('X-Request-Id', $requestId);
            }

            return $response;
        });
    })->create();
