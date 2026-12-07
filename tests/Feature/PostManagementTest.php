<?php

use App\Enums\PermissionName;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

test('authorized users can view manage posts page', function () {
    $permission = Permission::create(['name' => PermissionName::ManagePosts->value, 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->givePermissionTo($permission);

    $this->actingAs($user)
        ->get(route('admin.posts'))
        ->assertOk();
});

test('unauthorized users cannot view manage posts page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('admin.posts'))
        ->assertForbidden();
});

test('authorized users can create posts', function () {
    $permission = Permission::create(['name' => PermissionName::ManagePosts->value, 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->givePermissionTo($permission);

    $this->assertDatabaseCount('posts', 0);

    $postData = [
        'title' => 'Test Post',
        'slug' => 'test-post',
        'content' => '<p>This is test content</p>',
        'excerpt' => 'Test excerpt',
        'published' => true,
    ];

    Livewire::actingAs($user)
        ->test('pages::edit-post')
        ->set('form.title', $postData['title'])
        ->set('form.slug', $postData['slug'])
        ->set('form.content', $postData['content'])
        ->set('form.excerpt', $postData['excerpt'])
        ->set('form.published', $postData['published'])
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseCount('posts', 1);
    $this->assertDatabaseHas('posts', [
        'title' => $postData['title'],
        'slug' => $postData['slug'],
        'user_id' => $user->id,
    ]);
});

test('posts can be published and unpublished', function () {
    $post = Post::factory()->draft()->create();

    expect($post->isDraft())->toBeTrue();

    $post->publish();
    $post->refresh();

    expect($post->isPublished())->toBeTrue();

    $post->unpublish();
    $post->refresh();

    expect($post->isDraft())->toBeTrue();
});

test('post slugs are unique', function () {
    $slug1 = Post::generateUniqueSlug('Test Title');
    Post::factory()->create(['slug' => $slug1]);

    $slug2 = Post::generateUniqueSlug('Test Title');

    expect($slug1)->not->toBe($slug2);
    expect($slug2)->toContain('test-title');
});

test('authorized users can delete posts', function () {
    $permission = Permission::create(['name' => PermissionName::ManagePosts->value, 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->givePermissionTo($permission);

    $post = Post::factory()->create();

    $this->assertDatabaseHas('posts', ['id' => $post->id]);

    Livewire::actingAs($user)
        ->test('pages::manage-posts')
        ->call('deletePost', $post->id);

    $this->assertDatabaseMissing('posts', ['id' => $post->id]);
});
