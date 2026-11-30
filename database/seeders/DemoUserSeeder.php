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

        $created->forceFill(['public_id' => $publicId])->save();

        if ($created->role === UserRole::Entrepreneur) {
            $created->entrepreneurProfile()->create($profile);
        } else {
            $created->investorProfile()->create($profile);
        }
    }
}
