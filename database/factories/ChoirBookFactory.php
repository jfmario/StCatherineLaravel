<?php

namespace Database\Factories;

use App\Models\ChoirBook;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChoirBook>
 */
class ChoirBookFactory extends Factory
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
            'sort_key' => fake()->unique()->numerify('choir-book-####'),
            'semantic_version' => fake()->semver(),
            'date' => fake()->dateTimeBetween('now', '+1 year'),
            'target_copies' => fake()->numberBetween(10, 100),
        ];
    }

    /**
     * Give the choir book a subtitle and instructions text.
     */
    public function withInstructions(): static
    {
        return $this->state(fn (): array => [
            'subtitle' => fake()->words(3, true),
            'instructions' => fake()->paragraph(),
        ]);
    }
}
