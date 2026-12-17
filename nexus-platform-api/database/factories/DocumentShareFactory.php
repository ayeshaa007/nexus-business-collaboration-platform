<?php

namespace Database\Factories;

use App\Enums\DocumentSharePermission;
use App\Models\Document;
use App\Models\DocumentShare;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentShare>
 */
class DocumentShareFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'document_id' => Document::factory(),
            'shared_with_user_id' => User::factory(),
            'shared_by_user_id' => User::factory(),
            'permission' => DocumentSharePermission::View,
            'expires_at' => null,
            'revoked_at' => null,
        ];
    }

    public function download(): static
    {
        return $this->state(fn (array $attributes): array => [
            'permission' => DocumentSharePermission::Download,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'expires_at' => now()->subDay(),
        ]);
    }

    public function revoked(): static
    {
        return $this->state(fn (array $attributes): array => [
            'revoked_at' => now(),
        ]);
    }
}
