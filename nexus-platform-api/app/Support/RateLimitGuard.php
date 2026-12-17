<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;

final class RateLimitGuard
{
    /**
     * Atomically consume one attempt when the key is under its limit.
     *
     * Incrementing first and comparing the returned count closes the
     * check-then-hit race where concurrent requests could both observe an
     * allowed count before either one recorded a hit.
     *
     * @return int|null Null when the attempt is allowed; otherwise seconds until retry.
     */
    public static function consume(string $key, int $maxAttempts, int $decaySeconds): ?int
    {
        $maxAttempts = max(1, $maxAttempts);
        $decaySeconds = max(1, $decaySeconds);

        $hits = RateLimiter::hit($key, $decaySeconds);

        if ($hits <= $maxAttempts) {
            return null;
        }

        return max(1, RateLimiter::availableIn($key));
    }
}
