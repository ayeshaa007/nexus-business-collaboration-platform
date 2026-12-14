<?php

namespace Database\Factories;

use App\Enums\EscrowStatus;
use App\Models\Deal;
use App\Models\DealEscrow;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DealEscrow>
 */
class DealEscrowFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterMaking(function (DealEscrow $escrow): void {
            $deal = $escrow->relationLoaded('deal')
                ? $escrow->deal
                : ($escrow->deal_id === null ? null : Deal::query()->find($escrow->deal_id));

            if ($deal === null) {
                return;
            }

            $escrow->initiated_by_id ??= $deal->initiated_by_id;
            $escrow->funder_id ??= $deal->investor_id;
            $escrow->beneficiary_id ??= $deal->entrepreneur_id;
            $escrow->currency ??= $deal->currency->value;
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
            'deal_id' => Deal::factory(),
            'initiated_by_id' => null,
            'funder_id' => null,
            'beneficiary_id' => null,
            'amount_minor' => 100_000,
            'currency' => null,
            'status' => EscrowStatus::Pending,
        ];
    }

    public function funded(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => EscrowStatus::Funded,
            'funded_at' => now(),
        ]);
    }

    public function releaseRequested(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => EscrowStatus::ReleaseRequested,
            'funded_at' => now(),
            'release_requested_at' => now(),
        ]);
    }

    public function released(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => EscrowStatus::Released,
            'funded_at' => now(),
            'release_requested_at' => now(),
            'released_at' => now(),
        ]);
    }

    public function refunded(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => EscrowStatus::Refunded,
            'funded_at' => now(),
            'refunded_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => EscrowStatus::Cancelled,
            'cancelled_at' => now(),
        ]);
    }
}
