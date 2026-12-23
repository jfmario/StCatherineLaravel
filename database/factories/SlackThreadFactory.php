<?php

namespace Database\Factories;

use App\Models\SlackThread;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SlackThread>
 */
class SlackThreadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel_id' => 'C'.fake()->unique()->numerify('########'),
            'thread_ts' => fake()->numerify('17########.######'),
        ];
    }
}
