<?php

namespace Database\Factories;

use App\Enums\MeetingActivityAction;
use App\Enums\MeetingStatus;
use App\Enums\MeetingType;
use App\Models\Meeting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Meeting>
 */
class MeetingFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterCreating(function (Meeting $meeting): void {
            if ($meeting->activities()->where('action', MeetingActivityAction::Created->value)->doesntExist()) {
                $meeting->activities()->create([
                    'actor_id' => $meeting->organizer_id,
                    'action' => MeetingActivityAction::Created,
                    'new_values' => [
                        'title' => $meeting->title,
                        'status' => $meeting->status->value,
                    ],
                ]);
            }
        });
    }

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organizer_id' => User::factory()->entrepreneur(),
            'deal_id' => null,
            'title' => fake()->sentence(4),
            'description' => fake()->optional()->paragraph(),
            'agenda' => fake()->optional()->sentence(8),
            'starts_at' => now()->addDays(2)->setTime(10, 0),
            'ends_at' => fn (array $attributes) => Carbon::parse($attributes['starts_at'])->addHour(),
            'timezone' => 'UTC',
            'status' => MeetingStatus::Scheduled,
            'meeting_type' => MeetingType::Virtual,
            'location' => null,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => MeetingStatus::Completed,
            'completed_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => [
            'status' => MeetingStatus::Cancelled,
            'cancelled_at' => now(),
            'cancellation_reason' => 'Cancelled for testing.',
        ]);
    }

    public function past(): static
    {
        return $this->state(fn (): array => [
            'starts_at' => now()->subHours(2),
            'ends_at' => now()->subHour(),
        ]);
    }

    public function inPerson(): static
    {
        return $this->state(fn (): array => [
            'meeting_type' => MeetingType::InPerson,
            'location' => fake()->address(),
        ]);
    }
}
