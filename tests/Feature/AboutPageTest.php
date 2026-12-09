<?php

use App\Models\File;
use App\Models\Page;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('the site links to the about page', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee(route('about'), false);
});

test('the about page shows coming soon until a published page exists', function () {
    $this->get(route('about'))
        ->assertOk()
        ->assertSee('Coming soon');
});

test('the about page renders a published page named About', function () {
    Page::factory()->published()->create([
        'name' => 'About',
        'content' => '<p>Parish history</p>',
    ]);

    $this->get(route('about'))
        ->assertOk()
        ->assertSee('About')
        ->assertSee('Parish history')
        ->assertDontSee('Coming soon');
});

test('a draft about page stays coming soon', function () {
    Page::factory()->draft()->create([
        'name' => 'About',
        'content' => '<p>Hidden draft body</p>',
    ]);

    $this->get(route('about'))
        ->assertOk()
        ->assertSee('Coming soon')
        ->assertDontSee('Hidden draft body');
});

test('a page scheduled for later stays coming soon', function () {
    Page::factory()->scheduled()->create([
        'name' => 'About',
        'content' => '<p>Future parish history</p>',
    ]);

    $this->get(route('about'))
        ->assertOk()
        ->assertSee('Coming soon')
        ->assertDontSee('Future parish history');
});

test('the about page ignores a published page with a different name', function () {
    Page::factory()->published()->create([
        'name' => 'Ministries',
        'content' => '<p>Ministry teams</p>',
    ]);

    Page::factory()->published()->create([
        'name' => 'about',
        'content' => '<p>Lowercase about</p>',
    ]);

    $this->get(route('about'))
        ->assertOk()
        ->assertSee('Coming soon')
        ->assertDontSee('Ministry teams')
        ->assertDontSee('Lowercase about');
});

test('the about page lists attachments for the published page', function () {
    Storage::fake('public_s3');

    $page = Page::factory()->published()->create([
        'name' => 'About',
        'content' => '<p>Parish history</p>',
    ]);

    File::factory()->pdf()->create([
        'attachable_type' => Page::class,
        'attachable_id' => $page->id,
        'name' => 'parish-guide.pdf',
    ]);

    $this->get(route('about'))
        ->assertOk()
        ->assertSee('Attachments')
        ->assertSee('parish-guide.pdf');
});

test('the about page shows the liturgical greeting for the season', function (string $date, string $greeting) {
    $this->travelTo(CarbonImmutable::parse($date, 'America/New_York'));

    $this->get(route('about'))
        ->assertOk()
        ->assertSee($greeting);
})->with([
    'default' => ['2026-09-15 12:00', 'Christ is in our midst! He is and ever shall be.'],
    'christmas' => ['2026-12-25 12:00', 'Christ is born! Glorify Him.'],
    'paschal' => ['2026-04-13 12:00', 'Christ is risen! He is risen indeed.'],
]);

test('the about page shows its hardcoded heading before the greeting and content', function () {
    Page::factory()->published()->create(['name' => 'About', 'content' => '<p>Parish history</p>']);

    $this->get(route('about'))
        ->assertOk()
        ->assertSeeInOrder(['About our parish', 'Christ is', 'Parish history']);
});

test('page content shows the page title unless told not to', function () {
    Page::factory()->published()->create(['name' => 'History', 'content' => '<p>Long ago</p>']);

    Livewire::test('page-content', ['name' => 'Fake'])->assertDontSee('Long ago');
    Livewire::test('page-content', ['name' => 'History'])->assertSeeHtml('<h1')->assertSee('Long ago');
    Livewire::test('page-content', ['name' => 'History', 'showTitle' => false])->assertDontSeeHtml('<h1')->assertSee('Long ago');
});
