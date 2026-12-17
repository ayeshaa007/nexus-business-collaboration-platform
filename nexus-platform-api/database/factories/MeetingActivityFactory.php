<?php

namespace Database\Factories;

use App\Enums\MeetingActivityAction;
use App\Models\Meeting;
use App\Models\MeetingActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MeetingActivity>
 */
class MeetingActivityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'meeting_id' => Meeting::factory(),
            'actor_id' => User::factory(),
            'action' => MeetingActivityAction::DetailsUpdated,
            'old_values' => null,
            'new_values' => null,
            'metadata' => null,
        ];
    }
}
