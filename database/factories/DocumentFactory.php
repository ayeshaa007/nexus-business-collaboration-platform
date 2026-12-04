<?php

namespace Database\Factories;

use App\Enums\DocumentCategory;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $extension = 'pdf';

        return [
            'owner_id' => User::factory(),
            'original_name' => fake()->words(3, true).'.'.$extension,
            'stored_path' => 'documents/'.Str::ulid().'.'.$extension,
            'mime_type' => 'application/pdf',
            'extension' => $extension,
            'size' => fake()->numberBetween(1024, 5 * 1024 * 1024),
            'category' => DocumentCategory::PitchDeck,
            'description' => fake()->optional()->sentence(),
            'disk' => 'local',
        ];
    }
}
