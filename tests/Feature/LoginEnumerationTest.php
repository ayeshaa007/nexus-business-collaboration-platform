<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginEnumerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_unknown_email_and_wrong_password_return_identical_responses(): void
    {
        User::factory()->entrepreneur()->create([
            'email' => 'known@example.com',
            'password' => 'password123',
        ]);

        $unknown = $this->postJson('/api/v1/auth/login', [
            'email' => 'nobody@example.com',
            'password' => 'password123',
            'role' => 'entrepreneur',
        ]);

        $wrongPassword = $this->postJson('/api/v1/auth/login', [
            'email' => 'known@example.com',
            'password' => 'not-the-password',
            'role' => 'entrepreneur',
        ]);

        $unknown->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'The provided credentials are incorrect.');

        $wrongPassword->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'The provided credentials are incorrect.');

        $this->assertSame($unknown->json(), $wrongPassword->json());
        $this->assertGuest();
    }

    public function test_unknown_email_still_performs_a_password_hash_check(): void
    {
        Hash::spy();

        Hash::shouldReceive('check')
            ->once()
            ->andReturn(false);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'nobody@example.com',
            'password' => 'password123',
            'role' => 'entrepreneur',
        ])->assertUnprocessable();

        Hash::shouldHaveReceived('check')->once();
    }

    public function test_known_email_with_wrong_password_performs_a_password_hash_check(): void
    {
        $user = User::factory()->entrepreneur()->create([
            'email' => 'known@example.com',
            'password' => 'password123',
        ]);

        Hash::spy();

        Hash::shouldReceive('check')
            ->once()
            ->with('not-the-password', $user->password)
            ->andReturn(false);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'known@example.com',
            'password' => 'not-the-password',
            'role' => 'entrepreneur',
        ])->assertUnprocessable();

        Hash::shouldHaveReceived('check')
            ->once()
            ->with('not-the-password', $user->password);
    }

    public function test_successful_login_is_unaffected_by_the_dummy_hash_path(): void
    {
        $user = User::factory()->entrepreneur()->create([
            'email' => 'known@example.com',
            'password' => 'password123',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'known@example.com',
            'password' => 'password123',
            'role' => 'entrepreneur',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $user->public_id);

        $this->assertAuthenticatedAs($user);
    }
}
