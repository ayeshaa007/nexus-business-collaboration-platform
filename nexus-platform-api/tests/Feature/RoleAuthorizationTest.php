<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_protected_resources_require_authentication(): void
    {
        $this->getJson('/api/v1/investors')->assertUnauthorized();
        $this->getJson('/api/v1/entrepreneurs')->assertUnauthorized();
        $this->getJson('/api/v1/admin/users')->assertUnauthorized();
    }

    public function test_entrepreneur_can_browse_investors_but_not_entrepreneurs(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        User::factory()->investor()->create();

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/investors')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/entrepreneurs')
            ->assertForbidden()
            ->assertJsonPath('success', false);
    }

    public function test_investor_can_browse_entrepreneurs_but_not_investors(): void
    {
        $investor = User::factory()->investor()->create();
        User::factory()->entrepreneur()->create();

        $this->actingAs($investor)
            ->getJson('/api/v1/entrepreneurs')
            ->assertOk();

        $this->actingAs($investor)
            ->getJson('/api/v1/investors')
            ->assertForbidden();
    }

    public function test_admin_can_access_both_directories_and_the_admin_endpoint(): void
    {
        $admin = User::factory()->admin()->create();

        User::factory()->entrepreneur()->create();
        User::factory()->investor()->create();

        $this->actingAs($admin)->getJson('/api/v1/investors')->assertOk();
        $this->actingAs($admin)->getJson('/api/v1/entrepreneurs')->assertOk();
        $this->actingAs($admin)->getJson('/api/v1/admin/users')->assertOk();
    }

    public function test_non_admin_users_cannot_access_admin_routes(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/admin/users')
            ->assertForbidden();

        $this->actingAs($investor)
            ->getJson('/api/v1/admin/users')
            ->assertForbidden();
    }

    public function test_directory_responses_include_profiles_and_pagination_meta(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();
        $entrepreneur->entrepreneurProfile()->update(['startup_name' => 'TechWave AI']);

        $this->actingAs($investor)
            ->getJson('/api/v1/entrepreneurs')
            ->assertOk()
            ->assertJsonPath('data.0.profile.startupName', 'TechWave AI')
            ->assertJsonPath('meta.pagination.total', 1);
    }
}
