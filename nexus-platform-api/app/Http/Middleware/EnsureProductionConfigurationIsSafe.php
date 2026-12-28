<?php

namespace App\Http\Middleware;

use App\Support\ProductionConfiguration;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuse to serve API traffic when production is configured unsafely.
 *
 * The most important case is APP_DEBUG=true, which would turn unexpected
 * exceptions into a source of stack traces, file paths and SQL fragments.
 * Maintenance and deployment Artisan commands are not affected because this
 * middleware only runs for HTTP requests.
 */
class EnsureProductionConfigurationIsSafe
{
    public function handle(Request $request, Closure $next): Response
    {
        $issues = ProductionConfiguration::blockingIssues();

        if ($issues !== []) {
            $requestId = (string) Str::uuid();

            Log::critical('Blocked API request because production configuration is unsafe.', [
                'request_id' => $requestId,
                'issues' => $issues,
                'path' => $request->path(),
            ]);

            // Construct the JSON response directly so this guard still works
            // when APP_KEY itself is the missing/broken setting.
            return new JsonResponse([
                'success' => false,
                'message' => 'Service is temporarily unavailable due to a configuration error.',
                'meta' => ['request_id' => $requestId],
            ], 503, ['X-Request-Id' => $requestId]);
        }

        return $next($request);
    }
}
