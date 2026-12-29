<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_entrepreneur_can_register_and_receives_a_bearer_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'New Entrepreneur',
            'email' => 'New.Entrepreneur@Example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'entrepreneur',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'new.entrepreneur@example.com')
            ->assertJsonPath('data.user.role', 'entrepreneur')
            ->assertJsonPath('data.user.profile.startupName', null)
            ->assertJsonPath('data.tokenType', 'Bearer')
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.password');

        $this->assertIsString($response->json('data.token'));
        $this->assertNotSame('', $response->json('data.token'));

        $user = User::query()->where('email', 'new.entrepreneur@example.com')->firstOrFail();

        $this->assertSame(26, strlen($user->public_id));
        $this->assertDatabaseHas('entrepreneur_profiles', ['user_id' => $user->id]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => User::class,
        ]);

        // Registration must not establish a cookie session; the returned
        // bearer token is the only credential issued.
        $this->assertGuest();
    }

    public function test_investor_can_register(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'New Investor',
            'email' => 'new.investor@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'investor',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.user.role', 'investor');

        $user = User::query()->where('email', 'new.investor@example.com')->firstOrFail();

        $this->assertDatabaseHas('investor_profiles', ['user_id' => $user->id]);
    }

    public function test_admin_role_cannot_be_assigned_through_public_registration(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Would-be Admin',
            'email' => 'admin.escalation@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'admin',
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['role']);

        $this->assertDatabaseMissing('users', ['email' => 'admin.escalation@example.com']);
    }

    public function test_extra_admin_flags_in_the_request_are_ignored(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Entrepreneur',
            'email' => 'mass.assignment@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'entrepreneur',
            'is_admin' => true,
            'public_id' => 'attacker-controlled',
        ]);

        $response->assertCreated();

        $user = User::query()->where('email', 'mass.assignment@example.com')->firstOrFail();

        $this->assertSame(UserRole::Entrepreneur, $user->role);
        $this->assertNotSame('attacker-controlled', $user->public_id);
    }

    public function test_registration_validates_required_fields_and_password_confirmation(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'email' => 'not-an-email',
            'password' => 'short',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password', 'role']);
    }

    public function test_email_must_be_unique(): void
    {
        User::factory()->entrepreneur()->create(['email' => 'taken@example.com']);

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Someone Else',
            'email' => 'taken@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'entrepreneur',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }
}
