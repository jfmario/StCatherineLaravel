<?php

use App\Enums\PermissionName;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
        'content' => '<p>This is test content</p>',
        'excerpt' => 'Test excerpt',
        'published' => true,
    ];

    Livewire::actingAs($user)
        ->test('pages::edit-post')
        ->set('form.title', $postData['title'])
        ->set('form.content', $postData['content'])
        ->set('form.excerpt', $postData['excerpt'])
        ->set('form.published', $postData['published'])
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseCount('posts', 1);
    $this->assertDatabaseHas('posts', [
        'title' => $postData['title'],
        'slug' => 'test-post',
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

test('slug is generated from the title and made unique', function () {
    $permission = Permission::create(['name' => PermissionName::ManagePosts->value, 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->givePermissionTo($permission);

    foreach (range(1, 2) as $ignored) {
        Livewire::actingAs($user)
            ->test('pages::edit-post')
            ->set('form.title', 'Same Title')
            ->set('form.content', '<p>Body</p>')
            ->call('save')
            ->assertHasNoErrors();
    }

    expect(Post::pluck('slug')->all())->toBe(['same-title', 'same-title-1']);
});

test('editing a post keeps its slug when the title changes', function () {
    $permission = Permission::create(['name' => PermissionName::ManagePosts->value, 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->givePermissionTo($permission);
    $post = Post::factory()->create(['slug' => 'original-slug']);

    Livewire::actingAs($user)
        ->test('pages::edit-post', ['post' => $post])
        ->set('form.title', 'Brand New Title')
        ->call('save')
        ->assertHasNoErrors();

    expect($post->fresh())->title->toBe('Brand New Title')->slug->toBe('original-slug');
});

test('blank excerpt is stored as null and summary falls back to the first paragraph', function () {
    $permission = Permission::create(['name' => PermissionName::ManagePosts->value, 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->givePermissionTo($permission);

    Livewire::actingAs($user)
        ->test('pages::edit-post')
        ->set('form.title', 'No Excerpt')
        ->set('form.content', '<p></p><p>First &amp; <strong>best</strong></p><p>Second</p>')
        ->set('form.excerpt', '')
        ->call('save')
        ->assertHasNoErrors();

    $post = Post::firstWhere('title', 'No Excerpt');

    expect($post->excerpt)->toBeNull()
        ->and($post->summary)->toBe('First & best');
});

test('summary prefers the excerpt and handles content without paragraphs', function () {
    expect(Post::factory()->make(['excerpt' => 'Custom', 'content' => '<p>Other</p>'])->summary)->toBe('Custom')
        ->and(Post::factory()->make(['excerpt' => null, 'content' => 'Plain <em>text</em>'])->summary)->toBe('Plain text');
});

test('authorized users can upload a featured image', function () {
    Storage::fake('public_s3');

    $permission = Permission::create(['name' => PermissionName::ManagePosts->value, 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->givePermissionTo($permission);

    $component = Livewire::actingAs($user)
        ->test('pages::edit-post')
        ->set('featuredImageUpload', UploadedFile::fake()->image('featured.png'))
        ->assertHasNoErrors();

    $path = $component->get('form.featured_image_path');

    expect($path)->not->toBeNull();
    Storage::disk('public_s3')->assertExists($path);
    $this->assertDatabaseCount('files', 1);
});

test('featured image upload rejects non-image files', function () {
    Storage::fake('public_s3');

    $permission = Permission::create(['name' => PermissionName::ManagePosts->value, 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->givePermissionTo($permission);

    Livewire::actingAs($user)
        ->test('pages::edit-post')
        ->set('featuredImageUpload', UploadedFile::fake()->create('notes.txt', 10, 'text/plain'))
        ->assertSet('form.featured_image_path', null);

    $this->assertDatabaseCount('files', 0);
});
