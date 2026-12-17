<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request): Limit {
            // Meeting-room signalling and presence endpoints use their own,
            // higher limits below. Return `none` only when the route actually
            // carries one of those dedicated throttles, so future routes that
            // lack one keep the general API cap.
            if ($this->hasDedicatedMeetingLimiter($request)) {
                return Limit::none();
            }

            return Limit::perMinute(60)->by(
                $request->user()?->getAuthIdentifier() ?: $request->ip(),
            );
        });

        // In-call clients poll signals roughly once per second and send a
        // heartbeat every few seconds, so these endpoints need headroom far
        // beyond the general 60/minute API cap while still bounding abuse.
        RateLimiter::for('signalling', function (Request $request): Limit {
            return Limit::perMinute(240)->by($this->meetingRoomKey($request));
        });

        RateLimiter::for('presence', function (Request $request): Limit {
            return Limit::perMinute(120)->by($this->meetingRoomKey($request));
        });

        // Brute-force protection keyed by the attempted account and IP, not
        // just IP. Login, password reset, and email verification use separate
        // limiter buckets so one flow cannot lock out another.
        RateLimiter::for('login', function (Request $request): Limit {
            return Limit::perMinute(5)->by($this->accountThrottleKey($request));
        });

        RateLimiter::for('password-reset', function (Request $request): Limit {
            return Limit::perMinute(5)->by($this->accountThrottleKey($request));
        });

        RateLimiter::for('email-verification', function (Request $request): Limit {
            return Limit::perMinute(5)->by($this->emailVerificationThrottleKey($request));
        });

        // Emailed reset links must open the React SPA, not a backend Blade view.
        ResetPassword::createUrlUsing(function (User $user, string $token): string {
            return rtrim((string) config('app.frontend_url'), '/').'/reset-password?'.http_build_query([
                'token' => $token,
                'email' => $user->email,
            ]);
        });

        // Verification emails open the SPA. The signed API URL travels inside
        // the SPA link so the frontend can call the authenticated endpoint
        // without the backend needing to sign a frontend URL.
        VerifyEmail::createUrlUsing(function (User $user): string {
            $signedApiUrl = URL::temporarySignedRoute(
                'api.v1.auth.email.verify',
                now()->addMinutes((int) config('auth.verification.expire', 60)),
                [
                    'id' => $user->getKey(),
                    'hash' => sha1($user->getEmailForVerification()),
                ],
            );

            return rtrim((string) config('app.frontend_url'), '/').'/verify-email?'.http_build_query([
                'url' => $signedApiUrl,
            ]);
        });
    }

    /**
     * Determine whether the route carries one of the dedicated meeting-room
     * throttles. The general API limiter must be skipped only for these
     * endpoints; any other route keeps the standard 60/minute cap.
     */
    private function hasDedicatedMeetingLimiter(Request $request): bool
    {
        $middleware = $request->route()?->middleware() ?? [];

        return in_array('throttle:signalling', $middleware, true)
            || in_array('throttle:presence', $middleware, true);
    }

    private function accountThrottleKey(Request $request): string
    {
        $email = Str::lower(trim((string) $request->input('email', '')));

        return $email.'|'.$request->ip();
    }

    private function emailVerificationThrottleKey(Request $request): string
    {
        $userId = $request->user()?->getAuthIdentifier();

        if ($userId !== null) {
            return 'user:'.$userId.'|'.$request->ip();
        }

        $routeId = $request->route('id');

        if (is_scalar($routeId) && (string) $routeId !== '') {
            return 'user:'.$routeId.'|'.$request->ip();
        }

        return $this->accountThrottleKey($request);
    }

    /**
     * Key a meeting-room limiter by participant and room so one call cannot
     * exhaust another call's allowance for the same user.
     */
    private function meetingRoomKey(Request $request): string
    {
        $actor = $request->user()?->getAuthIdentifier() ?? $request->ip();
        $room = $request->route('room');

        if (is_object($room) && method_exists($room, 'getRouteKey')) {
            $room = $room->getRouteKey();
        }

        return $actor.'|'.(is_scalar($room) ? (string) $room : 'room');
    }
}
