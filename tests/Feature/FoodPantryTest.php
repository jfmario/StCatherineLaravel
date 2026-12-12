<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\FoodPantryMonth;
use App\Models\User;
use Database\Seeders\FoodPantryMonthSeeder;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->travelTo('2026-12-12 10:00:00');
});

function pantryManager(): User
{
    return User::factory()->create()->givePermissionTo(PermissionName::ManageFoodPantry->value);
}

test('public page shows previous, current and next two months with TBD for gaps', function () {
    FoodPantryMonth::factory()->create(['month' => '2026-10-01', 'item' => 'Soup']);
    FoodPantryMonth::factory()->create(['month' => '2026-11-01', 'item' => 'Rice (1 lb. bags)']);
    FoodPantryMonth::factory()->create(['month' => '2026-12-01', 'item' => 'Complete Canned Meals']);
    FoodPantryMonth::factory()->create(['month' => '2027-02-01', 'item' => 'Canned Fruit']);
    FoodPantryMonth::factory()->create(['month' => '2027-03-01', 'item' => 'Pasta Sauce']);

    $this->get(route('acts'))
        ->assertOk()
        ->assertSeeInOrder(['November', 'Rice (1 lb. bags)', 'December', 'Current Month', 'Complete Canned Meals', 'January', 'TBD', 'February', 'Canned Fruit'])
        ->assertDontSee('October')
        ->assertDontSee('Pasta Sauce');
});

test('public page shows TBD when nothing is entered', function () {
    $this->get(route('acts'))->assertOk()->assertSee('TBD');
});

test('seeder creates the last three months and is idempotent', function () {
    $this->seed(FoodPantryMonthSeeder::class);
    $this->seed(FoodPantryMonthSeeder::class);

    expect(FoodPantryMonth::count())->toBe(3)
        ->and(FoodPantryMonth::where('month', '2026-12-01')->value('item'))->toBe('Complete Canned Meals');
});

test('guests and unprivileged users cannot manage the food pantry', function () {
    $this->get(route('admin.food-pantry'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())
        ->get(route('admin.food-pantry'))
        ->assertForbidden();
});

test('council members can view the manager', function () {
    $this->actingAs(User::factory()->create()->assignRole(RoleName::Council))
        ->get(route('admin.food-pantry'))
        ->assertOk()
        ->assertSee('January 2027');
});

test('a manager can save an item from the dropdown', function () {
    $manager = pantryManager();

    Livewire::actingAs($manager)->test('pages::manage-food-pantry')
        ->call('edit', '2027-01-01')
        ->set('selection', 'Canned Fruit')
        ->call('save')
        ->assertHasNoErrors();

    $row = FoodPantryMonth::where('month', '2027-01-01')->first();
    expect($row->item)->toBe('Canned Fruit')->and($row->created_by)->toBe($manager->id);
});

test('a manager can save a custom Other item', function () {
    Livewire::actingAs(pantryManager())->test('pages::manage-food-pantry')
        ->call('edit', '2027-01-01')
        ->set('selection', '__other__')
        ->set('customItem', 'Canned Beans')
        ->call('save')
        ->assertHasNoErrors();

    expect(FoodPantryMonth::where('month', '2027-01-01')->value('item'))->toBe('Canned Beans');
});

test('Other requires a custom item and unknown dropdown values are rejected', function () {
    Livewire::actingAs(pantryManager())->test('pages::manage-food-pantry')
        ->call('edit', '2027-01-01')
        ->set('selection', '__other__')
        ->call('save')
        ->assertHasErrors(['customItem'])
        ->set('selection', 'Anything Else')
        ->call('save')
        ->assertHasErrors(['selection']);

    expect(FoodPantryMonth::count())->toBe(0);
});

test('editing an existing custom item preselects Other', function () {
    FoodPantryMonth::factory()->create(['month' => '2027-01-01', 'item' => 'Canned Beans']);

    Livewire::actingAs(pantryManager())->test('pages::manage-food-pantry')
        ->call('edit', '2027-01-01')
        ->assertSet('selection', '__other__')
        ->assertSet('customItem', 'Canned Beans');
});

test('past months cannot be edited', function () {
    Livewire::actingAs(pantryManager())->test('pages::manage-food-pantry')
        ->call('edit', '2026-11-01')
        ->assertNotFound();
});

test('unauthorized users cannot save', function () {
    Livewire::actingAs(User::factory()->create())->test('pages::manage-food-pantry')
        ->assertForbidden();
});

test('a manager can clear a month back to TBD', function () {
    FoodPantryMonth::factory()->create(['month' => '2027-01-01']);

    Livewire::actingAs(pantryManager())->test('pages::manage-food-pantry')
        ->call('clear', '2027-01-01');

    expect(FoodPantryMonth::count())->toBe(0);
});
