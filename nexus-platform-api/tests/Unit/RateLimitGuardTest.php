<?php

namespace Tests\Unit;

use App\Support\RateLimitGuard;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class RateLimitGuardTest extends TestCase
{
    public function test_consume_allows_exactly_the_configured_attempts(): void
    {
        $key = 'rate-limit-guard:'.Str::uuid();

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->assertNull(RateLimitGuard::consume($key, 3, 60));
            $this->assertSame($attempt, RateLimiter::attempts($key));
        }

        $retryAfter = RateLimitGuard::consume($key, 3, 60);

        $this->assertIsInt($retryAfter);
        $this->assertGreaterThan(0, $retryAfter);
        $this->assertLessThanOrEqual(60, $retryAfter);

        // The rejected attempt is still recorded so a concurrent caller cannot
        // reuse the same slot.
        $this->assertSame(4, RateLimiter::attempts($key));
    }

    public function test_consume_allows_attempts_again_after_the_decay_window(): void
    {
        $key = 'rate-limit-guard:'.Str::uuid();

        $this->assertNull(RateLimitGuard::consume($key, 1, 60));
        $this->assertNotNull(RateLimitGuard::consume($key, 1, 60));

        $this->travel(61)->seconds();

        $this->assertNull(RateLimitGuard::consume($key, 1, 60));
    }
}
