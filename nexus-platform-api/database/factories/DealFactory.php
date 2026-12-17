<?php

namespace Database\Factories;

use App\Enums\DealActivityAction;
use App\Enums\DealCurrency;
use App\Enums\DealStatus;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Deal>
 */
class DealFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterCreating(function (Deal $deal): void {
            if ($deal->activities()->where('action', DealActivityAction::Created->value)->doesntExist()) {
                $deal->activities()->create([
                    'actor_id' => $deal->initiated_by_id,
                    'action' => DealActivityAction::Created,
                    'new_values' => [
                        'title' => $deal->title,
                        'status' => $deal->status->value,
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
            'entrepreneur_id' => User::factory()->entrepreneur(),
            'investor_id' => User::factory()->investor(),
            'initiated_by_id' => fn (array $attributes) => $attributes['entrepreneur_id'],
            'title' => fake()->sentence(4),
            'description' => fake()->optional()->paragraph(),
            'proposed_amount_minor' => fake()->numberBetween(100_00, 5_000_000_00),
            'currency' => DealCurrency::USD,
            'status' => DealStatus::Proposed,
            'expected_close_date' => fake()->optional()->dateTimeBetween('+1 week', '+6 months')?->format('Y-m-d'),
            'last_activity_at' => now(),
        ];
    }
}
