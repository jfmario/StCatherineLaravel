<?php

namespace Database\Factories;

use App\Enums\ChoirBookPieceType;
use App\Enums\PagePreference;
use App\Models\ChoirBook;
use App\Models\ChoirBookPiece;
use App\Models\MusicLibraryEntry;
use App\Models\TextLibraryEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChoirBookPiece>
 */
class ChoirBookPieceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'choir_book_id' => ChoirBook::factory(),
            'position' => fake()->numberBetween(1, 100),
            'type' => fake()->randomElement(ChoirBookPieceType::cases()),
            'data' => ['title' => fake()->sentence(), 'content' => fake()->paragraph()],
            'page_preference' => fake()->optional()->randomElement(PagePreference::cases()),
            'exclude_from_toc' => false,
            'copies' => 1,
        ];
    }

    /**
     * Indicate that the piece is a header.
     */
    public function header(): static
    {
        return $this->state(fn (): array => [
            'type' => ChoirBookPieceType::Header,
            'data' => [
                'title' => fake()->sentence(),
                'content' => fake()->paragraph(),
            ],
        ]);
    }

    /**
     * Indicate that the piece references a text library entry.
     */
    public function textLibrary(): static
    {
        return $this->state(fn (): array => [
            'type' => ChoirBookPieceType::TextLibrary,
            'data' => [
                'text_library_entry_id' => TextLibraryEntry::factory(),
            ],
        ]);
    }

    /**
     * Indicate that the piece references a music library entry.
     */
    public function musicLibrary(): static
    {
        return $this->state(fn (): array => [
            'type' => ChoirBookPieceType::MusicLibrary,
            'data' => [
                'music_library_entry_id' => MusicLibraryEntry::factory(),
                'page_start' => fake()->optional()->numberBetween(1, 10),
                'page_end' => fake()->optional()->numberBetween(11, 20),
            ],
        ]);
    }

    /**
     * Indicate that the piece must start on a recto page.
     */
    public function recto(): static
    {
        return $this->state(fn (): array => [
            'page_preference' => PagePreference::Recto,
        ]);
    }

    /**
     * Indicate that the piece must start on a verso page.
     */
    public function verso(): static
    {
        return $this->state(fn (): array => [
            'page_preference' => PagePreference::Verso,
        ]);
    }

    /**
     * Indicate that the piece should be excluded from the table of contents.
     */
    public function excludedFromToc(): static
    {
        return $this->state(fn (): array => [
            'exclude_from_toc' => true,
        ]);
    }
}
