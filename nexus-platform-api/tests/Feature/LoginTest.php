<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_user_can_login_with_valid_credentials_and_matching_role(): void
    {
        $user = User::factory()->entrepreneur()->create([
            'email' => 'sarah@example.com',
            'password' => 'password123',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'sarah@example.com',
            'password' => 'password123',
            'role' => 'entrepreneur',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.id', $user->public_id)
            ->assertJsonPath('data.user.role', 'entrepreneur')
            ->assertJsonPath('data.tokenType', 'Bearer')
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.password');

        $this->assertIsString($response->json('data.token'));
        $this->assertNotSame('', $response->json('data.token'));
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => User::class,
        ]);

        // Login issues a bearer token instead of a cookie session.
        $this->assertGuest();
    }

    public function test_email_is_normalized_before_authentication(): void
    {
        User::factory()->entrepreneur()->create([
            'email' => 'sarah@example.com',
            'password' => 'password123',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => '  SARAH@EXAMPLE.COM ',
            'password' => 'password123',
            'role' => 'entrepreneur',
        ])->assertOk();
    }

    public function test_login_rejects_invalid_password(): void
    {
        User::factory()->entrepreneur()->create([
            'email' => 'sarah@example.com',
            'password' => 'password123',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'sarah@example.com',
            'password' => 'wrong-password',
            'role' => 'entrepreneur',
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'The provided credentials are incorrect.');

        $this->assertGuest();
    }

    public function test_login_rejects_a_role_that_does_not_match_the_database_role(): void
    {
        User::factory()->entrepreneur()->create([
            'email' => 'sarah@example.com',
            'password' => 'password123',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'sarah@example.com',
            'password' => 'password123',
            'role' => 'investor',
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('message', 'The selected account type does not match this account.');

        $this->assertGuest();
    }

    public function test_admin_can_login_with_the_admin_role(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin@example.com',
            'password' => 'password123',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@example.com',
            'password' => 'password123',
            'role' => 'admin',
        ])->assertOk()->assertJsonPath('data.user.role', 'admin');

        $this->assertGuest();
    }

    public function test_authenticated_user_can_be_retrieved(): void
    {
        $user = User::factory()->investor()->create();

        $this->actingAs($user)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->public_id)
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonPath('data.role', 'investor')
            ->assertJsonMissingPath('data.password');
    }

    public function test_unauthenticated_user_cannot_be_retrieved(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_user_can_logout(): void
    {
        $user = User::factory()->entrepreneur()->create();
        $token = $user->createToken('nexus-auth-token')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Signed out successfully.');

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => User::class,
        ]);

        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_login_is_rate_limited_after_five_attempts(): void
    {
        User::factory()->entrepreneur()->create([
            'email' => 'throttled@example.com',
            'password' => 'password123',
        ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'throttled@example.com',
                'password' => 'wrong-password',
                'role' => 'entrepreneur',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'throttled@example.com',
            'password' => 'wrong-password',
            'role' => 'entrepreneur',
        ])->assertTooManyRequests();
    }
}
