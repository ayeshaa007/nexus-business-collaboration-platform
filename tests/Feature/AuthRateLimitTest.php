<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_exhausted_login_limit_does_not_block_password_reset_or_verification(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->entrepreneur()->create([
            'email' => 'scoped-login@example.com',
            'password' => 'password123',
        ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
                'role' => 'entrepreneur',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
            'role' => 'entrepreneur',
        ])->assertTooManyRequests();

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => $user->email,
        ])->assertOk();

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertUnprocessable();

        $this->actingAs($user)
            ->postJson('/api/v1/auth/email/verification-notification')
            ->assertOk();

        // The login bucket remains exhausted; the other flows did not reset it.
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
            'role' => 'entrepreneur',
        ])->assertTooManyRequests();
    }

    public function test_exhausted_password_reset_limit_does_not_block_login_or_verification(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->entrepreneur()->create([
            'email' => 'scoped-reset@example.com',
            'password' => 'password123',
        ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/forgot-password', [
                'email' => $user->email,
            ])->assertOk();
        }

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => $user->email,
        ])->assertTooManyRequests();

        // Forgot and reset share the password-reset bucket.
        $this->postJson('/api/v1/auth/reset-password', [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertTooManyRequests();

        $this->actingAs($user)
            ->postJson('/api/v1/auth/email/verification-notification')
            ->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
            'role' => 'entrepreneur',
        ])->assertOk();
    }

    public function test_exhausted_verification_limit_does_not_block_login_or_password_reset(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->entrepreneur()->create([
            'email' => 'scoped-verify@example.com',
            'password' => 'password123',
        ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->actingAs($user)
                ->postJson('/api/v1/auth/email/verification-notification')
                ->assertOk();
        }

        $this->actingAs($user)
            ->postJson('/api/v1/auth/email/verification-notification')
            ->assertTooManyRequests();

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => $user->email,
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
            'role' => 'entrepreneur',
        ])->assertOk();
    }
}
