<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class BearerTokenAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_registration_token_authenticates_requests_without_a_session(): void
    {
        $register = $this->postJson('/api/v1/auth/register', [
            'name' => 'Token Founder',
            'email' => 'token.founder@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'entrepreneur',
        ]);

        $register->assertCreated()
            ->assertJsonPath('data.tokenType', 'Bearer');

        $token = (string) $register->json('data.token');
        $this->assertNotSame('', $token);

        $this->withBearerToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email', 'token.founder@example.com')
            ->assertJsonPath('data.role', 'entrepreneur');
    }

    public function test_login_token_authenticates_protected_routes_and_invalid_tokens_are_rejected(): void
    {
        $user = User::factory()->investor()->create([
            'email' => 'token.investor@example.com',
            'password' => 'password123',
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'token.investor@example.com',
            'password' => 'password123',
            'role' => 'investor',
        ]);

        $login->assertOk()
            ->assertJsonPath('data.user.id', $user->public_id)
            ->assertJsonPath('data.tokenType', 'Bearer');

        $token = (string) $login->json('data.token');

        $this->withBearerToken($token)
            ->getJson('/api/v1/profile')
            ->assertOk()
            ->assertJsonPath('data.id', $user->public_id)
            ->assertJsonPath('data.email', $user->email);

        $this->withBearerToken('not-a-real-token')
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Unauthenticated.');

        $this->app['auth']->forgetGuards();
        $this->flushHeaders()
            ->withHeader('Origin', 'http://localhost:5173')
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }

    public function test_logout_revokes_the_current_token_and_leaves_other_tokens_valid(): void
    {
        $user = User::factory()->entrepreneur()->create([
            'email' => 'multi.device@example.com',
            'password' => 'password123',
        ]);

        $firstLogin = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
            'role' => 'entrepreneur',
        ])->assertOk();

        $secondLogin = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
            'role' => 'entrepreneur',
        ])->assertOk();

        $firstToken = (string) $firstLogin->json('data.token');
        $secondToken = (string) $secondLogin->json('data.token');

        $this->withBearerToken($firstToken)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Signed out successfully.');

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->withBearerToken($firstToken)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        $this->withBearerToken($secondToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->public_id);
    }

    public function test_password_reset_revokes_existing_bearer_tokens(): void
    {
        $user = User::factory()->entrepreneur()->create([
            'email' => 'reset.tokens@example.com',
            'password' => 'password123',
        ]);

        $token = (string) $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
            'role' => 'entrepreneur',
        ])->assertOk()->json('data.token');

        $resetToken = Password::createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $resetToken,
            'email' => $user->email,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertOk()
            ->assertJsonPath('message', 'Password reset successfully. You can now sign in.');

        $this->withBearerToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    /**
     * Send a bearer token with fresh guards, matching a new real request.
     */
    private function withBearerToken(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }
}
