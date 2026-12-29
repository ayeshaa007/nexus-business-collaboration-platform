<?php

use App\Http\Middleware\EnsureProductionConfigurationIsSafe;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Responses\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// Exception details are only allowed when the app is explicitly running in
// local development with debugging enabled. A production deploy that leaves
// APP_DEBUG=true must not leak internals to API clients.
$allowDebugDetails = static fn (): bool => (bool) config('app.debug')
    && config('app.env') === 'local';

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // API authentication is bearer-token only (Sanctum personal access
        // tokens). The stateful cookie/CSRF middleware is intentionally not
        // enabled because the SPA and API live on unrelated sites.
        $middleware->throttleApi();
        $middleware->api(prepend: [EnsureProductionConfigurationIsSafe::class]);
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) use ($allowDebugDetails): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error('The given data was invalid.', 422, $exception->errors());
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error('Unauthenticated.', 401);
        });

        $exceptions->render(function (AuthorizationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error(
                $exception->getMessage() !== '' ? $exception->getMessage() : 'This action is unauthorized.',
                403,
            );
        });

        $exceptions->render(function (ModelNotFoundException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error('Resource not found.', 404);
        });

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error('Endpoint not found.', 404);
        });

        $exceptions->render(function (MethodNotAllowedHttpException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error('Method not allowed.', 405);
        });

        $exceptions->render(function (ThrottleRequestsException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error('Too many requests.', 429, [], [
                'retry_after' => $exception->getHeaders()['Retry-After'] ?? null,
            ])->withHeaders($exception->getHeaders());
        });

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) use ($allowDebugDetails) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $exception->getStatusCode();
            $isServerError = $status >= 500;

            $message = $exception->getMessage() !== ''
                ? $exception->getMessage()
                : (HttpResponse::$statusTexts[$status] ?? 'Request failed.');

            $meta = [];
            $headers = [];

            if ($isServerError) {
                $requestId = (string) Str::uuid();
                $meta['request_id'] = $requestId;
                $headers['X-Request-Id'] = $requestId;

                Log::error('API HTTP server exception.', [
                    'request_id' => $requestId,
                    'status' => $status,
                    'exception' => $exception::class,
                    'message' => $exception->getMessage(),
                    'method' => $request->method(),
                    'path' => $request->path(),
                ]);

                if (! $allowDebugDetails()) {
                    $message = 'An unexpected error occurred.';
                }
            }

            return ApiResponse::error($message, $status, [], $meta)->withHeaders($headers);
        });

        $exceptions->render(function (Throwable $exception, Request $request) use ($allowDebugDetails) {
            if (! $request->is('api/*')) {
                return null;
            }

            $requestId = (string) Str::uuid();

            Log::error('Unhandled API exception.', [
                'request_id' => $requestId,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
                'method' => $request->method(),
                'path' => $request->path(),
            ]);

            return ApiResponse::error(
                $allowDebugDetails() ? $exception->getMessage() : 'An unexpected error occurred.',
                500,
                [],
                ['request_id' => $requestId],
            )->withHeaders(['X-Request-Id' => $requestId]);
        });
    })->create();
