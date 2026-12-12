<?php

namespace Database\Seeders;

use App\Enums\FoodPantryItem;
use App\Models\FoodPantryMonth;
use Illuminate\Database\Seeder;

class FoodPantryMonthSeeder extends Seeder
{
    /**
     * Seed the ACTS Food Pantry months (runs in every environment).
     */
    public function run(): void
    {
        $months = [
            '2026-10-01' => FoodPantryItem::Soup,
            '2026-11-01' => FoodPantryItem::Rice,
            '2026-12-01' => FoodPantryItem::CompleteCannedMeals,
        ];

        foreach ($months as $month => $item) {
            FoodPantryMonth::updateOrCreate(['month' => $month], ['item' => $item->value]);
        }
    }
}
