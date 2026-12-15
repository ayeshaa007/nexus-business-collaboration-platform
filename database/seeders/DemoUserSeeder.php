<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoUserSeeder extends Seeder
{
    /**
     * Seed the frontend's existing demo accounts for local development.
     *
     * This seeder is intentionally a no-op outside the local environment and
     * never overwrites an existing password or profile.
     */
    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command?->warn('Demo users were not seeded because the environment is not local.');

            return;
        }

        DB::transaction(function (): void {
            $this->seedUser(
                user: [
                    'public_id' => 'e1',
                    'name' => 'Sarah Johnson',
                    'email' => 'sarah@techwave.io',
                    'role' => UserRole::Entrepreneur,
                    'avatar_url' => 'https://images.pexels.com/photos/774909/pexels-photo-774909.jpeg',
                    'bio' => 'Serial entrepreneur with 10+ years of experience in SaaS and fintech.',
                ],
                profile: [
                    'startup_name' => 'TechWave AI',
                    'pitch_summary' => 'AI-powered financial analytics platform helping SMBs make data-driven decisions.',
                    'funding_needed' => '$1.5M',
                    'industry' => 'FinTech',
                    'location' => 'San Francisco, CA',
                    'founded_year' => 2021,
                    'team_size' => 12,
                ],
            );

            $this->seedUser(
                user: [
                    'public_id' => 'i1',
                    'name' => 'Michael Rodriguez',
                    'email' => 'michael@vcinnovate.com',
                    'role' => UserRole::Investor,
                    'avatar_url' => 'https://images.pexels.com/photos/2379004/pexels-photo-2379004.jpeg',
                    'bio' => 'Early-stage investor with focus on B2B SaaS and fintech. Previously founded and exited two startups.',
                ],
                profile: [
                    'investment_interests' => ['FinTech', 'SaaS', 'AI/ML'],
                    'investment_stage' => ['Seed', 'Series A'],
                    'portfolio_companies' => ['PayStream', 'DataSense', 'CloudSecure'],
                    'total_investments' => 12,
                    'minimum_investment' => '$250K',
                    'maximum_investment' => '$1.5M',
                    'location' => 'San Francisco, CA',
                ],
            );

            $this->seedUser(
                user: [
                    'public_id' => 'e2',
                    'name' => 'David Chen',
                    'email' => 'david@greenlife.co',
                    'role' => UserRole::Entrepreneur,
                    'avatar_url' => 'https://images.pexels.com/photos/614810/pexels-photo-614810.jpeg',
                    'bio' => 'Environmental scientist turned entrepreneur. Passionate about sustainable solutions.',
                ],
                profile: [
                    'startup_name' => 'GreenLife Solutions',
                    'pitch_summary' => 'Biodegradable packaging alternatives for consumer goods and food industry.',
                    'funding_needed' => '$2M',
                    'industry' => 'CleanTech',
                    'location' => 'Portland, OR',
                    'founded_year' => 2020,
                    'team_size' => 8,
                ],
            );

            $this->seedUser(
                user: [
                    'public_id' => 'e3',
                    'name' => 'Maya Patel',
                    'email' => 'maya@healthpulse.com',
                    'role' => UserRole::Entrepreneur,
                    'avatar_url' => 'https://images.pexels.com/photos/415829/pexels-photo-415829.jpeg',
                    'bio' => 'Former healthcare professional with an MBA. Building tech to improve patient care.',
                ],
                profile: [
                    'startup_name' => 'HealthPulse',
                    'pitch_summary' => 'Mobile platform connecting patients with mental health professionals in real-time.',
                    'funding_needed' => '$800K',
                    'industry' => 'HealthTech',
                    'location' => 'Boston, MA',
                    'founded_year' => 2022,
                    'team_size' => 5,
                ],
            );

            $this->seedUser(
                user: [
                    'public_id' => 'e4',
                    'name' => 'James Wilson',
                    'email' => 'james@urbanfarm.io',
                    'role' => UserRole::Entrepreneur,
                    'avatar_url' => 'https://images.pexels.com/photos/220453/pexels-photo-220453.jpeg',
                    'bio' => 'Agricultural engineer focused on urban farming solutions and food security.',
                ],
                profile: [
                    'startup_name' => 'UrbanFarm',
                    'pitch_summary' => 'IoT-enabled vertical farming systems for urban environments and food deserts.',
                    'funding_needed' => '$3M',
                    'industry' => 'AgTech',
                    'location' => 'Chicago, IL',
                    'founded_year' => 2019,
                    'team_size' => 14,
                ],
            );

            $this->seedUser(
                user: [
                    'public_id' => 'i2',
                    'name' => 'Jennifer Lee',
                    'email' => 'jennifer@impactvc.org',
                    'role' => UserRole::Investor,
                    'avatar_url' => 'https://images.pexels.com/photos/1181686/pexels-photo-1181686.jpeg',
                    'bio' => 'Impact investor focused on climate tech, sustainable agriculture, and clean energy.',
                ],
                profile: [
                    'investment_interests' => ['CleanTech', 'AgTech', 'Sustainability'],
                    'investment_stage' => ['Seed', 'Series A', 'Series B'],
                    'portfolio_companies' => ['SolarFlow', 'EcoPackage', 'CleanWater Solutions'],
                    'total_investments' => 18,
                    'minimum_investment' => '$500K',
                    'maximum_investment' => '$3M',
                    'location' => 'New York, NY',
                ],
            );

            $this->seedUser(
                user: [
                    'public_id' => 'i3',
                    'name' => 'Robert Torres',
                    'email' => 'robert@healthventures.com',
                    'role' => UserRole::Investor,
                    'avatar_url' => 'https://images.pexels.com/photos/834863/pexels-photo-834863.jpeg',
                    'bio' => 'Healthcare-focused investor with medical background. Looking for innovations in patient care and biotech.',
                ],
                profile: [
                    'investment_interests' => ['HealthTech', 'BioTech', 'Medical Devices'],
                    'investment_stage' => ['Series A', 'Series B'],
                    'portfolio_companies' => ['MediTrack', 'BioGenics', 'Patient+'],
                    'total_investments' => 9,
                    'minimum_investment' => '$1M',
                    'maximum_investment' => '$5M',
                    'location' => 'Boston, MA',
                ],
            );
        });
    }

    /**
     * @param  array<string, mixed>  $user
     * @param  array<string, mixed>  $profile
     */
    private function seedUser(array $user, array $profile): void
    {
        $existing = User::query()->where('email', $user['email'])->first();

        if ($existing !== null) {
            if ($existing->role !== $user['role']) {
                $this->command?->warn("Demo user {$user['email']} exists with a different role; leaving it untouched.");

                return;
            }

            // Local demo accounts must stay usable while sensitive routes
            // require a verified email. This only runs in the local environment.
            if (! $existing->hasVerifiedEmail()) {
                $existing->forceFill(['email_verified_at' => now()])->save();
            }

            if ($user['role'] === UserRole::Entrepreneur) {
                $existing->entrepreneurProfile()->firstOrCreate([], $profile);
            } else {
                $existing->investorProfile()->firstOrCreate([], $profile);
            }

            return;
        }

        // The demo password is only ever written when creating a brand-new local account.
        $publicId = $user['public_id'];
        unset($user['public_id']);

        $created = User::create([
            ...$user,
            'password' => 'password123',
        ]);

        $created->forceFill([
            'public_id' => $publicId,
            'email_verified_at' => now(),
        ])->save();

        if ($created->role === UserRole::Entrepreneur) {
            $created->entrepreneurProfile()->create($profile);
        } else {
            $created->investorProfile()->create($profile);
        }
    }
}
