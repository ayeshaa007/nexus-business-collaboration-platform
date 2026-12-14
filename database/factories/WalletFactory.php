<?php

namespace Database\Factories;

use App\Enums\WalletCurrency;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Wallet>
 */
class WalletFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'currency' => WalletCurrency::USD,
            'balance_minor' => 0,
            'reserved_minor' => 0,
        ];
    }

    public function forUser(User $user): static
    {
        return $this->state(fn (array $attributes): array => [
            'user_id' => $user->id,
        ]);
    }

    public function currency(WalletCurrency $currency): static
    {
        return $this->state(fn (array $attributes): array => [
            'currency' => $currency,
        ]);
    }

    public function withBalance(int $minorUnits): static
    {
        return $this->state(fn (array $attributes): array => [
            'balance_minor' => $minorUnits,
        ]);
    }

    public function withReserved(int $minorUnits): static
    {
        return $this->state(fn (array $attributes): array => [
            'reserved_minor' => $minorUnits,
        ]);
    }
}
