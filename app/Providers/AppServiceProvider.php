<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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
            // higher limits below. Returning `none` here prevents the general
            // API cap from stacking on top of those dedicated limiters.
            if ($this->isMeetingRoomRequest($request)) {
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

        // Brute-force protection keyed by the attempted account and IP, not just IP.
        RateLimiter::for('auth', function (Request $request): Limit {
            $email = Str::lower((string) $request->input('email', ''));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });

        // Emailed reset links must open the React SPA, not a backend Blade view.
        ResetPassword::createUrlUsing(function (User $user, string $token): string {
            return rtrim((string) config('app.frontend_url'), '/').'/reset-password?'.http_build_query([
                'token' => $token,
                'email' => $user->email,
            ]);
        });
    }

    /**
     * Determine whether the request targets the dedicated meeting-room
     * signalling/presence routes, which have their own rate limiters.
     */
    private function isMeetingRoomRequest(Request $request): bool
    {
        $name = $request->route()?->getName();

        return is_string($name) && str_starts_with($name, 'api.v1.meeting-rooms.');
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
