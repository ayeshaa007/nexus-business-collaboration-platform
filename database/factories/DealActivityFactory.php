<?php

namespace Database\Factories;

use App\Enums\DealActivityAction;
use App\Models\Deal;
use App\Models\DealActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DealActivity>
 */
class DealActivityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'deal_id' => Deal::factory(),
            'actor_id' => User::factory(),
            'action' => DealActivityAction::StatusChanged,
            'old_values' => ['status' => 'proposed'],
            'new_values' => ['status' => 'under_discussion'],
            'metadata' => [],
        ];
    }
}
