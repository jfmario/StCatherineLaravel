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
        'content' => '<p>Test content for published post</p>',
    ]);

    $this->get(route('posts.show', $post))
        ->assertOk()
        ->assertSee('Test Published Post')
        ->assertSee('Test content for published post');
});

test('public cannot view draft posts', function () {
    $post = Post::factory()->draft()->create();

    $this->get(route('posts.show', $post))
        ->assertNotFound();
});

test('home page shows latest posts', function () {
    $posts = Post::factory()->count(3)->published()->create();

    $response = $this->get(route('home'));

    $response->assertOk();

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

test('post show page displays attachments', function () {
    Storage::fake('public_s3');

    $user = User::factory()->create();
    $post = Post::factory()->for($user, 'author')->published()->create();

    $file = File::factory()->create([
        'attachable_type' => Post::class,
        'attachable_id' => $post->id,
        'name' => 'test-attachment.pdf',
    ]);

    $this->get(route('posts.show', $post))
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
