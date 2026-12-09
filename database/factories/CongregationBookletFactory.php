<?php

namespace Database\Factories;

use App\Models\CongregationBooklet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CongregationBooklet>
 */
class CongregationBookletFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'sort_key' => fake()->unique()->numerify('congregation-booklet-####'),
            'semantic_version' => fake()->semver(),
            'date' => fake()->dateTimeBetween('now', '+1 year'),
        ];
    }

    /**
     * Give the booklet a subtitle and description.
     */
    public function withDescription(): static
    {
        return $this->state(fn (): array => [
            'subtitle' => fake()->words(3, true),
            'description' => fake()->paragraph(),
        ]);
    }
}
