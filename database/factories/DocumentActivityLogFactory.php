<?php

namespace Database\Factories;

use App\Enums\DocumentActivityAction;
use App\Models\Document;
use App\Models\DocumentActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentActivityLog>
 */
class DocumentActivityLogFactory extends Factory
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
            'actor_id' => User::factory(),
            'action' => DocumentActivityAction::Uploaded,
            'metadata' => [],
        ];
    }
}
