<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

test('non-admins cannot access the permissions page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.permissions'))
        ->assertForbidden();
});

test('admins see the link and can sync another users permissions', function () {
    $admin = User::factory()->create()->assignRole(RoleName::Admin);
    $target = User::factory()->create();

    $this->actingAs($admin)->get(route('dashboard'))->assertSee('Manage User Permissions');

    Livewire::actingAs($admin)
        ->test('pages::manage-permissions')
        ->set('userId', $target->id)
        ->set('selected', [PermissionName::InviteUser->value])
        ->call('save')
        ->assertHasNoErrors();

    expect($target->fresh()->hasDirectPermission(PermissionName::InviteUser->value))->toBeTrue();
});

test('selecting a user preloads their permissions and unknown permissions are rejected', function () {
    $admin = User::factory()->create()->assignRole(RoleName::Admin);
    $target = User::factory()->create()->givePermissionTo(PermissionName::ManageMusicLibrary->value);

    Livewire::actingAs($admin)
        ->test('pages::manage-permissions')
        ->set('userId', $target->id)
        ->assertSet('selected', [PermissionName::ManageMusicLibrary->value])
        ->set('selected', ['bogus'])
        ->call('save')
        ->assertHasErrors('selected.0');
});

test('every defined permission is listed and saved even if not yet in the database', function () {
    $admin = User::factory()->create()->assignRole(RoleName::Admin);
    $target = User::factory()->create();
    Permission::query()->delete();

    $component = Livewire::actingAs($admin)->test('pages::manage-permissions')->set('userId', $target->id);

    foreach (PermissionName::cases() as $permission) {
        $component->assertSee($permission->value, escape: false);
    }

    $component->set('selected', [PermissionName::InviteUser->value])
        ->call('save')
        ->assertHasNoErrors();

    expect($target->fresh()->hasDirectPermission(PermissionName::InviteUser->value))->toBeTrue();
});
