<?php

namespace Database\Factories;

use App\Enums\CongregationBookletEntryType;
use App\Enums\Speaker;
use App\Models\CongregationBooklet;
use App\Models\CongregationBookletEntry;
use App\Models\TextLibraryEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CongregationBookletEntry>
 */
class CongregationBookletEntryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'congregation_booklet_id' => CongregationBooklet::factory(),
            'position' => fake()->numberBetween(1, 100),
            'type' => CongregationBookletEntryType::PlainText,
            'data' => [
                'title' => fake()->sentence(),
                'text' => fake()->paragraph(),
            ],
        ];
    }

    /**
     * Indicate that the entry is inline text.
     */
    public function plainText(): static
    {
        return $this->state(fn (): array => [
            'type' => CongregationBookletEntryType::PlainText,
            'data' => [
                'title' => fake()->sentence(),
                'text' => fake()->paragraph(),
            ],
        ]);
    }

    /**
     * Indicate that the entry is a speaker and text.
     */
    public function speakerText(): static
    {
        return $this->state(fn (): array => [
            'type' => CongregationBookletEntryType::SpeakerText,
            'data' => [
                'title' => fake()->optional()->sentence(),
                'speaker' => Speaker::Priest->value,
                'text' => fake()->paragraph(),
            ],
        ]);
    }

    /**
     * Indicate that the entry is a prayer and response.
     */
    public function prayerResponse(): static
    {
        return $this->state(fn (): array => [
            'type' => CongregationBookletEntryType::PrayerResponse,
            'data' => [
                'title' => fake()->optional()->sentence(),
                'speaker' => Speaker::Priest->value,
                'text' => fake()->sentence(),
                'response_speaker' => Speaker::PeopleAndChoir->value,
                'response_text' => fake()->sentence(),
            ],
        ]);
    }

    /**
     * Indicate that the entry references a text library entry.
     */
    public function textLibrary(): static
    {
        return $this->state(fn (): array => [
            'type' => CongregationBookletEntryType::TextLibrary,
            'data' => [
                'text_library_entry_id' => TextLibraryEntry::factory()->create()->id,
                'show_title' => true,
            ],
        ]);
    }
}
