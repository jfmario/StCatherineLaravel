<?php

use App\Models\ChoirBook;
use App\Support\ChoirBookPdf;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake()->buildTemporaryUrlsUsing(fn (string $path): string => 'https://signed.test/'.$path);
});

test('guests see only published choir books in sort order without sort keys', function () {
    ChoirBook::factory()->published()->create(['name' => 'Second Book', 'sort_key' => 'zz-second', 'subtitle' => 'Lent', 'semantic_version' => '2.1.0']);
    ChoirBook::factory()->published()->create(['name' => 'First Book', 'sort_key' => 'aa-first', 'semantic_version' => '1.0.0']);
    ChoirBook::factory()->create(['name' => 'Draft Book', 'sort_key' => 'mm-draft']);

    $this->get(route('choir-books'))
        ->assertOk()
        ->assertSeeInOrder(['First Book', 'v1.0.0', 'Second Book', 'Lent', 'v2.1.0'])
        ->assertDontSee('Draft Book')
        ->assertDontSee('aa-first')
        ->assertDontSee('zz-second');
});

test('a published book links to its PDF through a presigned url when one exists', function () {
    $withPdf = ChoirBook::factory()->published()->create(['name' => 'Has Pdf']);
    ChoirBook::factory()->published()->create(['name' => 'No Pdf', 'sort_key' => 'zzz']);
    Storage::put(ChoirBookPdf::path($withPdf), 'pdf');

    $this->get(route('choir-books'))
        ->assertOk()
        ->assertSee('https://signed.test/'.ChoirBookPdf::path($withPdf))
        ->assertSee('No Pdf')
        ->assertSee('href="https://signed.test/', false)
        ->assertSee('target="_blank"', false);

    expect(substr_count($this->get(route('choir-books'))->getContent(), 'https://signed.test/'))->toBe(1);
});

test('the empty state shows when nothing is published and the nav links to the page', function () {
    $this->get(route('choir-books'))
        ->assertSee('No choir books are available yet.')
        ->assertSee(route('choir-books'));
});
