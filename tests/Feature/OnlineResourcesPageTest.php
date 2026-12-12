<?php

use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the online resources page lives at the legacy url', function () {
    expect(route('online-resources', absolute: false))->toBe('/references/online-resources');

    $this->get('/references/online-resources')->assertOk();
});

test('the online resources page shows coming soon until a published page exists', function () {
    $this->get(route('online-resources'))
        ->assertOk()
        ->assertSee('Online Resources')
        ->assertSee('Coming soon');
});

test('the online resources page renders a published page named Online Resources', function () {
    Page::factory()->published()->create([
        'name' => 'Online Resources',
        'content' => '<p>Ancient Faith podcasts</p>',
    ]);

    $this->get(route('online-resources'))
        ->assertOk()
        ->assertSee('Ancient Faith podcasts')
        ->assertDontSee('Coming soon');
});

test('a draft online resources page stays coming soon', function () {
    Page::factory()->draft()->create([
        'name' => 'Online Resources',
        'content' => '<p>Hidden draft body</p>',
    ]);

    $this->get(route('online-resources'))
        ->assertOk()
        ->assertSee('Coming soon')
        ->assertDontSee('Hidden draft body');
});

test('the home page does not link to the online resources page', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertDontSee(route('online-resources'), false);
});
