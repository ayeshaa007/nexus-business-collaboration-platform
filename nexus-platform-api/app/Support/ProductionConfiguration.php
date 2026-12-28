<?php

namespace App\Support;

/**
 * Production security posture checks.
 *
 * These checks are intentionally explicit and conservative. They are used by
 * the `security:check` deployment command and by the runtime middleware that
 * refuses to serve API traffic when a fatal misconfiguration is detected.
 */
final class ProductionConfiguration
{
    public static function isProduction(): bool
    {
        return config('app.env') === 'production';
    }

    /**
     * All production hardening issues for the current configuration.
     *
     * @return list<string>
     */
    public static function issues(): array
    {
        $issues = [];

        if (config('app.debug')) {
            $issues[] = 'APP_DEBUG must be false.';
        }

        if (! self::hasValidAppKey()) {
            $issues[] = 'APP_KEY must be a valid 32-byte key (generate one with php artisan key:generate).';
        }

        if (! config('session.secure')) {
            $issues[] = 'SESSION_SECURE_COOKIE must be true so session cookies are HTTPS-only.';
        }

        if (! config('session.encrypt')) {
            $issues[] = 'SESSION_ENCRYPT must be true so session payloads are encrypted.';
        }

        if (! config('session.http_only', true)) {
            $issues[] = 'SESSION_HTTP_ONLY must be true so JavaScript cannot read the session cookie.';
        }

        if (strtolower((string) config('session.same_site', 'lax')) === 'none' && ! config('session.secure')) {
            $issues[] = 'SameSite=None requires SESSION_SECURE_COOKIE=true.';
        }

        if (! str_starts_with((string) config('app.url'), 'https://')) {
            $issues[] = 'APP_URL must use https:// in production.';
        }

        $frontendUrl = (string) config('app.frontend_url', '');

        if (! self::isHttpsUrl($frontendUrl)) {
            $issues[] = 'FRONTEND_URL must be a valid https:// URL in production.';
        } elseif (self::isLocalHost($frontendUrl)) {
            $issues[] = 'FRONTEND_URL must not point at a local development host.';
        }

        $origins = array_map('strval', (array) config('cors.allowed_origins', []));

        if ($origins === [] || in_array('*', $origins, true)) {
            $issues[] = 'CORS_ALLOWED_ORIGINS must list explicit HTTPS origins (no wildcard).';
        }

        foreach ($origins as $origin) {
            if (self::isLocalHost($origin)) {
                $issues[] = 'CORS_ALLOWED_ORIGINS must not contain local development origins.';
                break;
            }
        }

        foreach ($origins as $origin) {
            if ($origin === '*' || self::isLocalHost($origin)) {
                continue;
            }

            if (! self::isHttpsUrl($origin)) {
                $issues[] = 'CORS_ALLOWED_ORIGINS must use https:// for every origin.';
                break;
            }
        }

        $stateful = array_map('strval', (array) config('sanctum.stateful', []));

        if ($stateful === [] || in_array('*', $stateful, true)) {
            $issues[] = 'SANCTUM_STATEFUL_DOMAINS must list explicit SPA domains (no wildcard).';
        }

        foreach ($stateful as $domain) {
            if (self::isLocalHost($domain)) {
                $issues[] = 'SANCTUM_STATEFUL_DOMAINS must not contain local development hosts.';
                break;
            }
        }

        return array_values(array_unique($issues));
    }

    /**
     * Issues severe enough to stop serving API traffic entirely.
     *
     * @return list<string>
     */
    public static function blockingIssues(): array
    {
        if (! self::isProduction()) {
            return [];
        }

        $issues = [];

        if (config('app.debug')) {
            $issues[] = 'APP_DEBUG must be false.';
        }

        if (! self::hasValidAppKey()) {
            $issues[] = 'APP_KEY must be a valid 32-byte key.';
        }

        if (in_array('*', (array) config('cors.allowed_origins', []), true)) {
            $issues[] = 'Credentialed CORS requests must not allow every origin.';
        }

        if (in_array('*', (array) config('sanctum.stateful', []), true)) {
            $issues[] = 'Sanctum stateful authentication must not allow every domain.';
        }

        return $issues;
    }

    private static function hasValidAppKey(): bool
    {
        $key = config('app.key');

        if (! is_string($key) || $key === '') {
            return false;
        }

        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);

            return is_string($decoded) && strlen($decoded) === 32;
        }

        return strlen($key) === 32;
    }

    private static function isHttpsUrl(string $value): bool
    {
        $parts = parse_url($value);

        return is_array($parts)
            && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && isset($parts['host'])
            && $parts['host'] !== '';
    }

    private static function isLocalHost(string $value): bool
    {
        $host = parse_url(
            str_contains($value, '://') ? $value : 'http://'.$value,
            PHP_URL_HOST,
        );

        return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }
}
