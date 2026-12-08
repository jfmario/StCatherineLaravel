<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Page;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function pageEditor(): User
{
    $permission = Permission::findOrCreate(PermissionName::ManagePages->value, 'web');

    return User::factory()->create()->givePermissionTo($permission);
}

test('guests are redirected from page management', function () {
    $this->get(route('admin.pages'))
        ->assertRedirect(route('login'));
});

test('editors can view the page manager', function () {
    $this->seed(RoleSeeder::class);

    $editor = User::factory()->create()->assignRole(RoleName::Editor);
    $page = Page::factory()->draft()->create(['name' => 'Parish History']);

    $this->actingAs($editor)
        ->get(route('admin.pages'))
        ->assertOk()
        ->assertSee('Parish History')
        ->assertSee('Draft');
});

test('choir members cannot view the page manager', function () {
    $this->seed(RoleSeeder::class);

    $choir = User::factory()->create()->assignRole(RoleName::Choir);

    $this->actingAs($choir)
        ->get(route('admin.pages'))
        ->assertForbidden();
});

test('users without permission cannot manage pages', function () {
    $user = User::factory()->create();
    $page = Page::factory()->create();

    $this->actingAs($user)
        ->get(route('admin.pages'))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('admin.pages.create'))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('admin.pages.edit', $page))
        ->assertForbidden();
});

test('authorized users can create and publish a page', function () {
    $user = pageEditor();

    $component = Livewire::actingAs($user)
        ->test('pages::edit-page')
        ->set('form.name', '  About  ')
        ->set('form.content', '<p>Parish history</p>')
        ->set('form.published', true)
        ->call('save')
        ->assertHasNoErrors();

    $page = Page::firstWhere('name', 'About');

    $component->assertRedirect(route('admin.pages.edit', $page));

    expect($page)->not->toBeNull()
        ->and($page->user_id)->toBe($user->id)
        ->and($page->content)->toBe('<p>Parish history</p>')
        ->and($page->isPublished())->toBeTrue();
});

test('a page requires a name and content', function () {
    Livewire::actingAs(pageEditor())
        ->test('pages::edit-page')
        ->set('form.name', '')
        ->set('form.content', '')
        ->call('save')
        ->assertHasErrors([
            'form.name' => 'required',
            'form.content' => 'required',
        ]);

    expect(Page::query()->count())->toBe(0);
});

test('page names must be unique regardless of case', function () {
    Page::factory()->create(['name' => 'About']);

    Livewire::actingAs(pageEditor())
        ->test('pages::edit-page')
        ->set('form.name', 'about')
        ->set('form.content', '<p>Another history</p>')
        ->call('save')
        ->assertHasErrors(['form.name' => 'The name has already been taken.']);

    expect(Page::query()->count())->toBe(1);
});

test('editing a page can keep its name', function () {
    $page = Page::factory()->published()->create(['name' => 'About']);

    Livewire::actingAs(pageEditor())
        ->test('pages::edit-page', ['page' => $page])
        ->set('form.content', '<p>Updated history</p>')
        ->set('form.published', false)
        ->call('save')
        ->assertHasNoErrors();

    expect($page->fresh())
        ->name->toBe('About')
        ->content->toBe('<p>Updated history</p>')
        ->isDraft()->toBeTrue();
});

test('authorized users can publish and unpublish pages', function () {
    $page = Page::factory()->draft()->create();

    Livewire::actingAs(pageEditor())
        ->test('pages::manage-pages')
        ->call('togglePublish', $page->id);

    expect($page->fresh()->isPublished())->toBeTrue();

    Livewire::actingAs(pageEditor())
        ->test('pages::manage-pages')
        ->call('togglePublish', $page->id);

    expect($page->fresh()->isDraft())->toBeTrue();
});

test('authorized users can delete pages', function () {
    $page = Page::factory()->create();

    Livewire::actingAs(pageEditor())
        ->test('pages::manage-pages')
        ->call('deletePage', $page->id);

    expect(Page::query()->find($page->id))->toBeNull();
});
