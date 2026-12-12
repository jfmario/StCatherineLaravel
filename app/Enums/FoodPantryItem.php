<?php

namespace App\Enums;

enum FoodPantryItem: string
{
    case CannedFruit = 'Canned Fruit';
    case CannedMeat = 'Canned Meat (Chicken, Tuna, etc.)';
    case CannedVegetables = 'Canned Vegetables';
    case Cereal = 'Cereal / Oatmeal or Grits';
    case CompleteCannedMeals = 'Complete Canned Meals';
    case Pasta = 'Pasta';
    case PastaSauce = 'Pasta Sauce (no glass jars)';
    case PeanutButterAndJelly = 'Peanut Butter & Jelly';
    case Rice = 'Rice (1 lb. bags)';
    case Soup = 'Soup';

    /**
     * The item names in alphabetical order, for use in a dropdown.
     *
     * @return list<string>
     */
    public static function alphabeticalValues(): array
    {
        $values = array_map(fn (self $item): string => $item->value, self::cases());
        sort($values, SORT_NATURAL | SORT_FLAG_CASE);

        return $values;
    }
}
