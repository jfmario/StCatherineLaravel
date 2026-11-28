<?php

namespace Database\Factories;

use App\Enums\Speaker;
use App\Enums\TextComponentType;
use App\Models\TextComponent;
use App\Models\TextLibraryEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TextComponent>
 */
class TextComponentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'text_library_entry_id' => TextLibraryEntry::factory(),
            'position' => 0,
            'type' => TextComponentType::PlainText,
            'text' => fake()->sentence(),
            'speaker' => null,
            'response_speaker' => null,
            'response_text' => null,
        ];
    }

    public function header(): static
    {
        return $this->state(['type' => TextComponentType::Header]);
    }

    public function speakerText(Speaker $speaker = Speaker::Priest): static
    {
        return $this->state(['type' => TextComponentType::SpeakerText, 'speaker' => $speaker]);
    }

    public function prayerResponse(Speaker $speaker = Speaker::Priest, Speaker $responseSpeaker = Speaker::PeopleAndChoir): static
    {
        return $this->state([
            'type' => TextComponentType::PrayerResponse,
            'speaker' => $speaker,
            'response_speaker' => $responseSpeaker,
            'response_text' => fake()->sentence(),
        ]);
    }
}
