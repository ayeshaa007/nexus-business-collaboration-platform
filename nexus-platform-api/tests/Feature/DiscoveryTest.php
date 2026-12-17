<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_discovery_requires_authentication(): void
    {
        $this->getJson('/api/v1/users')->assertUnauthorized();
    }

    public function test_entrepreneur_discovers_only_investors_and_admins_are_hidden(): void
    {
        $viewer = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create(['name' => 'Michael Rodriguez']);
        $otherEntrepreneur = User::factory()->entrepreneur()->create();
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($viewer)
            ->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.id', $investor->public_id)
            ->assertJsonPath('data.0.role', 'investor')
            ->assertJsonMissingPath('data.0.email');

        $ids = collect($response->json('data'))->pluck('id');

        $this->assertFalse($ids->contains($otherEntrepreneur->public_id));
        $this->assertFalse($ids->contains($admin->public_id));
        $this->assertFalse($ids->contains($viewer->public_id));
    }

    public function test_investor_discovers_only_entrepreneurs(): void
    {
        $viewer = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();
        $otherInvestor = User::factory()->investor()->create();

        $response = $this->actingAs($viewer)
            ->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.id', $entrepreneur->public_id);

        $this->assertNotContains($otherInvestor->public_id, collect($response->json('data'))->pluck('id'));
    }

    public function test_users_cannot_request_discovery_for_their_own_role(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/users?role=entrepreneur')
            ->assertForbidden();

        $this->actingAs($investor)
            ->getJson('/api/v1/users?role=investor')
            ->assertForbidden();
    }

    public function test_admin_role_cannot_be_requested_through_discovery(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        User::factory()->admin()->create();

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/users?role=admin')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role']);
    }

    public function test_discovery_search_matches_names_and_profile_fields(): void
    {
        $viewer = User::factory()->investor()->create();

        $maya = User::factory()->entrepreneur()->create(['name' => 'Maya Patel']);
        $maya->entrepreneurProfile()->update([
            'startup_name' => 'HealthPulse',
            'pitch_summary' => 'Mobile mental health support.',
            'industry' => 'HealthTech',
            'location' => 'Boston, MA',
        ]);

        $david = User::factory()->entrepreneur()->create(['name' => 'David Chen']);
        $david->entrepreneurProfile()->update([
            'startup_name' => 'GreenLife',
            'industry' => 'CleanTech',
            'location' => 'Portland, OR',
        ]);

        foreach (['Maya', 'HealthPulse', 'mental health', 'Boston', 'HealthTech'] as $search) {
            $response = $this->actingAs($viewer)
                ->getJson('/api/v1/users?search='.urlencode($search))
                ->assertOk();

            $this->assertSame([$maya->public_id], collect($response->json('data'))->pluck('id')->all(), $search);
        }
    }

    public function test_discovery_filters_and_funding_ranges_are_applied_server_side(): void
    {
        $viewer = User::factory()->investor()->create();

        $small = User::factory()->entrepreneur()->create();
        $small->entrepreneurProfile()->update([
            'industry' => 'CleanTech',
            'location' => 'Portland, OR',
            'funding_needed' => '$250K',
        ]);

        $medium = User::factory()->entrepreneur()->create();
        $medium->entrepreneurProfile()->update([
            'industry' => 'HealthTech',
            'location' => 'Boston, MA',
            'funding_needed' => '$2M',
        ]);

        $large = User::factory()->entrepreneur()->create();
        $large->entrepreneurProfile()->update([
            'industry' => 'FinTech',
            'location' => 'San Francisco, CA',
            'funding_needed' => '$8M',
        ]);

        $this->actingAs($viewer)
            ->getJson('/api/v1/users?industry=HealthTech')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.id', $medium->public_id);

        $this->actingAs($viewer)
            ->getJson('/api/v1/users?location=Portland')
            ->assertOk()
            ->assertJsonPath('data.0.id', $small->public_id);

        $this->actingAs($viewer)
            ->getJson('/api/v1/users?fundingRange=under_500k')
            ->assertOk()
            ->assertJsonPath('data.0.id', $small->public_id);

        $this->actingAs($viewer)
            ->getJson('/api/v1/users?fundingRange=500k_1m')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 0);

        $this->actingAs($viewer)
            ->getJson('/api/v1/users?fundingRange=1m_5m')
            ->assertOk()
            ->assertJsonPath('data.0.id', $medium->public_id);

        $this->actingAs($viewer)
            ->getJson('/api/v1/users?fundingRange=over_5m')
            ->assertOk()
            ->assertJsonPath('data.0.id', $large->public_id);
    }

    public function test_investor_stage_and_interest_filters_are_applied(): void
    {
        $viewer = User::factory()->entrepreneur()->create();

        $fintech = User::factory()->investor()->create();
        $fintech->investorProfile()->update([
            'investment_stage' => ['Seed', 'Series A'],
            'investment_interests' => ['FinTech', 'SaaS'],
        ]);

        $health = User::factory()->investor()->create();
        $health->investorProfile()->update([
            'investment_stage' => ['Series B'],
            'investment_interests' => ['HealthTech'],
        ]);

        $this->actingAs($viewer)
            ->getJson('/api/v1/users?stage=Series+A')
            ->assertOk()
            ->assertJsonPath('data.0.id', $fintech->public_id);

        $this->actingAs($viewer)
            ->getJson('/api/v1/users?interest=HealthTech')
            ->assertOk()
            ->assertJsonPath('data.0.id', $health->public_id);
    }

    public function test_discovery_paginates_and_validates_pagination_parameters(): void
    {
        $viewer = User::factory()->entrepreneur()->create();

        User::factory()->investor()->count(3)->create();

        $this->actingAs($viewer)
            ->getJson('/api/v1/users?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.pagination.currentPage', 2)
            ->assertJsonPath('meta.pagination.perPage', 2)
            ->assertJsonPath('meta.pagination.total', 3);

        $this->actingAs($viewer)
            ->getJson('/api/v1/users?per_page=100')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page']);

        $this->actingAs($viewer)
            ->getJson('/api/v1/users?page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['page']);
    }

    public function test_discovery_includes_filter_options_and_sorted_names(): void
    {
        $viewer = User::factory()->investor()->create();

        $zara = User::factory()->entrepreneur()->create(['name' => 'Zara']);
        $zara->entrepreneurProfile()->update(['industry' => 'FinTech', 'location' => 'Austin, TX']);

        $amir = User::factory()->entrepreneur()->create(['name' => 'Amir']);
        $amir->entrepreneurProfile()->update(['industry' => 'HealthTech', 'location' => 'Boston, MA']);

        $this->actingAs($viewer)
            ->getJson('/api/v1/users?sort=name&direction=asc')
            ->assertOk()
            ->assertJsonPath('data.0.id', $amir->public_id)
            ->assertJsonPath('data.1.id', $zara->public_id)
            ->assertJsonPath('meta.filters.industries.0', 'FinTech');
    }

    public function test_administrator_profiles_are_not_accessible_to_other_users(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/users/'.$admin->public_id)
            ->assertForbidden();

        $this->actingAs($admin)
            ->getJson('/api/v1/users/'.$admin->public_id)
            ->assertOk()
            ->assertJsonPath('data.role', 'admin');
    }
}
