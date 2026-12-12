<?php

namespace Database\Factories;

use App\Enums\FoodPantryItem;
use App\Models\FoodPantryMonth;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FoodPantryMonth>
 */
class FoodPantryMonthFactory extends Factory
{
    protected $model = FoodPantryMonth::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'month' => fake()->unique()->dateTimeBetween('now', '+10 years')->format('Y-m-01'),
            'item' => fake()->randomElement(FoodPantryItem::cases())->value,
        ];
    }
}
