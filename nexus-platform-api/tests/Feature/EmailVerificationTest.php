<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_registration_creates_an_unverified_user_and_sends_a_verification_email(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Unverified User',
            'email' => 'unverified@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'entrepreneur',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.user.emailVerified', false);

        $user = User::query()->where('email', 'unverified@example.com')->firstOrFail();

        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_verification_notification_points_at_the_spa_with_a_signed_api_url(): void
    {
        $user = User::factory()->unverified()->entrepreneur()->create();

        $this->assertNotNull(VerifyEmail::$createUrlCallback);

        $url = (VerifyEmail::$createUrlCallback)($user);

        $this->assertStringStartsWith(
            rtrim((string) config('app.frontend_url'), '/').'/verify-email?',
            $url,
        );

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertArrayHasKey('url', $query);
        $this->assertStringContainsString('/api/v1/auth/email/verify/'.$user->getKey().'/', $query['url']);
        $this->assertStringContainsString('signature=', $query['url']);
    }

    public function test_valid_signed_link_verifies_the_authenticated_user(): void
    {
        $user = User::factory()->unverified()->entrepreneur()->create();

        $this->actingAs($user)
            ->getJson($this->verificationUrl($user))
            ->assertOk()
            ->assertJsonPath('data.verified', true)
            ->assertJsonPath('message', 'Email address verified successfully.');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_verification_link_cannot_verify_a_different_account(): void
    {
        $owner = User::factory()->unverified()->entrepreneur()->create();
        $other = User::factory()->unverified()->investor()->create();

        $this->actingAs($other)
            ->getJson($this->verificationUrl($owner))
            ->assertForbidden();

        $this->assertFalse($owner->fresh()->hasVerifiedEmail());
    }

    public function test_verification_link_with_a_tampered_email_hash_is_rejected(): void
    {
        $user = User::factory()->unverified()->entrepreneur()->create();

        $url = $this->verificationUrl($user, [
            'hash' => sha1('someone-else@example.com'),
        ]);

        $this->actingAs($user)->getJson($url)->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_expired_verification_link_is_rejected(): void
    {
        $user = User::factory()->unverified()->entrepreneur()->create();

        $this->actingAs($user)
            ->getJson($this->verificationUrl($user, [], now()->subMinute()))
            ->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_verification_link_with_an_invalid_signature_is_rejected(): void
    {
        $user = User::factory()->unverified()->entrepreneur()->create();

        $this->actingAs($user)
            ->getJson($this->verificationUrl($user).'&signature=invalid')
            ->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_unauthenticated_requests_cannot_use_a_verification_link(): void
    {
        $user = User::factory()->unverified()->entrepreneur()->create();

        $this->getJson($this->verificationUrl($user))->assertUnauthorized();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_resend_sends_a_new_verification_email(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->entrepreneur()->create();

        $this->actingAs($user)
            ->postJson('/api/v1/auth/email/verification-notification')
            ->assertOk()
            ->assertJsonPath('data.verified', false)
            ->assertJsonPath('message', 'Verification email sent.');

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_resend_is_rate_limited(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->entrepreneur()->create();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->actingAs($user)
                ->postJson('/api/v1/auth/email/verification-notification')
                ->assertOk();
        }

        $this->actingAs($user)
            ->postJson('/api/v1/auth/email/verification-notification')
            ->assertTooManyRequests();
    }

    public function test_sensitive_routes_require_a_verified_email(): void
    {
        $user = User::factory()->unverified()->entrepreneur()->create();

        $this->actingAs($user)
            ->postJson('/api/v1/conversations', [])
            ->assertForbidden()
            ->assertJsonPath('message', 'Your email address is not verified.');

        $user->markEmailAsVerified();

        // Past the verification gate the request reaches validation, proving
        // the route is no longer blocked for verified users.
        $this->actingAs($user)
            ->postJson('/api/v1/conversations', [])
            ->assertUnprocessable();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function verificationUrl(
        User $user,
        array $overrides = [],
        ?Carbon $expiration = null,
    ): string {
        return URL::temporarySignedRoute(
            'api.v1.auth.email.verify',
            $expiration ?? now()->addMinutes(60),
            array_merge([
                'id' => $user->getKey(),
                'hash' => sha1($user->getEmailForVerification()),
            ], $overrides),
        );
    }
}
