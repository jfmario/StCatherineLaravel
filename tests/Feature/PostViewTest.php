<?php

use App\Models\File;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('public can view published posts index', function () {
    Post::factory()->count(3)->published()->create();
    Post::factory()->count(2)->draft()->create();

    $this->get(route('posts.index'))
        ->assertOk()
        ->assertSee('News & Posts');
});

test('public can view individual published post', function () {
    $post = Post::factory()->published()->create([
        'title' => 'Test Published Post',
        'slug' => 'test-published-post',
        'content' => '<p>Test content for published post</p>',
        'published_at' => '2026-12-08 12:00:00',
    ]);

    $url = route('posts.show', $post->showRouteParameters());

    expect($url)->toEndWith('/posts/2026/12/08/test-published-post');

    $this->get($url)
        ->assertOk()
        ->assertSee('Test Published Post')
        ->assertSee('Test content for published post');
});

test('public cannot view a post when the permalink date does not match', function () {
    $post = Post::factory()->published()->create([
        'slug' => 'test-published-post',
        'published_at' => '2026-12-08 12:00:00',
    ]);

    $this->get(route('posts.show', [
        'year' => '2026',
        'month' => '12',
        'day' => '07',
        'post' => $post->slug,
    ]))->assertNotFound();
});

test('public cannot view a post when the permalink date is not zero padded', function () {
    Post::factory()->published()->create([
        'slug' => 'test-published-post',
        'published_at' => '2026-12-08 12:00:00',
    ]);

    $this->get('/posts/2026/12/8/test-published-post')->assertNotFound();
});

test('public cannot view draft posts', function () {
    $post = Post::factory()->draft()->create([
        'slug' => 'draft-post',
    ]);

    $this->get(route('posts.show', [
        'year' => '2026',
        'month' => '12',
        'day' => '08',
        'post' => $post->slug,
    ]))->assertNotFound();
});

test('home page shows latest posts under visit us', function () {
    $posts = Post::factory()->count(2)->published()->create();
    Post::factory()->published()->create([
        'title' => 'Parish Picnic',
        'published_at' => now(),
    ]);

    $response = $this->get(route('home'));

    $response->assertOk()
        ->assertSeeInOrder([
            'Visit Us This Sunday',
            'Parish Picnic',
            'Schedule',
        ]);

    foreach ($posts as $post) {
        $response->assertSee($post->title);
    }
});

test('draft posts are not shown on home page', function () {
    $published = Post::factory()->published()->create(['title' => 'Published Post']);
    $draft = Post::factory()->draft()->create(['title' => 'Draft Post']);

    $this->get(route('home'))
        ->assertSee('Published Post')
        ->assertDontSee('Draft Post');
});

test('posts index is paginated', function () {
    Post::factory()->count(15)->published()->create();

    $response = $this->get(route('posts.index'));

    $response->assertOk();
});

test('posts index shows a featured image as a thumbnail', function () {
    Storage::fake('public_s3');

    Post::factory()->published()->create([
        'title' => 'Parish Picnic',
        'featured_image_path' => 'posts/picnic.jpg',
    ]);

    $this->get(route('posts.index'))
        ->assertOk()
        ->assertSee('posts/picnic.jpg', false)
        ->assertSee('h-24 w-32 shrink-0 rounded object-cover', false);
});

test('post show page displays attachments', function () {
    Storage::fake('public_s3');

    $user = User::factory()->create();
    $post = Post::factory()->for($user, 'author')->published()->create();

    $file = File::factory()->create([
        'attachable_type' => Post::class,
        'attachable_id' => $post->id,
        'name' => 'test-attachment.pdf',
    ]);

    $this->get(route('posts.show', $post->showRouteParameters()))
        ->assertOk()
        ->assertSee('Attachments')
        ->assertSee('test-attachment.pdf');
});

test('published scope filters correctly', function () {
    Post::factory()->count(3)->published()->create();
    Post::factory()->count(2)->draft()->create();

    $publishedPosts = Post::published()->get();

    expect($publishedPosts)->toHaveCount(3);
});

test('draft scope filters correctly', function () {
    Post::factory()->count(3)->published()->create();
    Post::factory()->count(2)->draft()->create();

    $draftPosts = Post::draft()->get();

    expect($draftPosts)->toHaveCount(2);
});
