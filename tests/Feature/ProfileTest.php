<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_requires_authentication(): void
    {
        $this->getJson('/api/v1/profile')
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }

    public function test_entrepreneur_can_retrieve_their_profile(): void
    {
        $user = User::factory()->entrepreneur()->create([
            'name' => 'Sarah Johnson',
            'bio' => 'Founder',
        ]);

        $user->entrepreneurProfile()->update([
            'startup_name' => 'TechWave AI',
            'industry' => 'FinTech',
        ]);

        $this->actingAs($user)
            ->getJson('/api/v1/profile')
            ->assertOk()
            ->assertJsonPath('data.id', $user->public_id)
            ->assertJsonPath('data.name', 'Sarah Johnson')
            ->assertJsonPath('data.profile.startupName', 'TechWave AI')
            ->assertJsonPath('data.profile.industry', 'FinTech')
            ->assertJsonMissingPath('data.password');
    }

    public function test_entrepreneur_can_update_their_profile(): void
    {
        $user = User::factory()->entrepreneur()->create();

        $response = $this->actingAs($user)->patchJson('/api/v1/profile', [
            'name' => 'Sarah Updated',
            'bio' => 'Updated bio',
            'startup_name' => 'TechWave AI',
            'pitch_summary' => 'AI analytics.',
            'funding_needed' => '$2M',
            'industry' => 'SaaS',
            'location' => 'San Francisco, CA',
            'founded_year' => 2021,
            'team_size' => 15,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.name', 'Sarah Updated')
            ->assertJsonPath('data.bio', 'Updated bio')
            ->assertJsonPath('data.profile.startupName', 'TechWave AI')
            ->assertJsonPath('data.profile.fundingNeeded', '$2M')
            ->assertJsonPath('data.profile.foundedYear', 2021)
            ->assertJsonPath('data.profile.teamSize', 15);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Sarah Updated',
        ]);
        $this->assertDatabaseHas('entrepreneur_profiles', [
            'user_id' => $user->id,
            'startup_name' => 'TechWave AI',
            'industry' => 'SaaS',
        ]);
    }

    public function test_investor_can_update_investor_specific_fields(): void
    {
        $user = User::factory()->investor()->create();

        $response = $this->actingAs($user)->patchJson('/api/v1/profile', [
            'investment_interests' => ['FinTech', 'SaaS'],
            'investment_stage' => ['Seed', 'Series A'],
            'portfolio_companies' => ['PayStream'],
            'total_investments' => 12,
            'minimum_investment' => '$250K',
            'maximum_investment' => '$1.5M',
            'location' => 'New York, NY',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.profile.investmentInterests', ['FinTech', 'SaaS'])
            ->assertJsonPath('data.profile.investmentStage', ['Seed', 'Series A'])
            ->assertJsonPath('data.profile.totalInvestments', 12)
            ->assertJsonPath('data.profile.minimumInvestment', '$250K')
            ->assertJsonPath('data.profile.location', 'New York, NY');

        $this->assertDatabaseHas('investor_profiles', [
            'user_id' => $user->id,
            'total_investments' => 12,
        ]);
    }

    public function test_profile_update_cannot_change_the_role(): void
    {
        $user = User::factory()->entrepreneur()->create();

        $this->actingAs($user)->patchJson('/api/v1/profile', [
            'role' => 'admin',
            'is_admin' => true,
        ])->assertOk();

        $this->assertSame('entrepreneur', $user->fresh()->role->value);
    }

    public function test_profile_update_validates_entrepreneur_fields(): void
    {
        $user = User::factory()->entrepreneur()->create();

        $this->actingAs($user)->patchJson('/api/v1/profile', [
            'founded_year' => 1800,
            'team_size' => 0,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['founded_year', 'team_size']);
    }

    public function test_public_profile_hides_the_email_of_other_users(): void
    {
        $viewer = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();

        $this->actingAs($viewer)
            ->getJson('/api/v1/users/'.$entrepreneur->public_id)
            ->assertOk()
            ->assertJsonPath('data.id', $entrepreneur->public_id)
            ->assertJsonPath('data.role', 'entrepreneur')
            ->assertJsonMissingPath('data.email');

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/users/'.$entrepreneur->public_id)
            ->assertOk()
            ->assertJsonPath('data.email', $entrepreneur->email);
    }
}
