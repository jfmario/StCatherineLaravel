<?php

namespace Database\Factories;

use App\Models\MusicLibraryChapter;
use App\Models\TextLibraryEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TextLibraryEntry>
 */
class TextLibraryEntryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'music_library_chapter_id' => MusicLibraryChapter::factory(),
            'name' => fake()->words(3, true),
            'pdf_display_name' => fake()->optional()->words(3, true),
            'sort_key' => fake()->unique()->numerify('text-####'),
        ];
    }
}
