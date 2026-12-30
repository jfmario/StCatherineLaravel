<?php

use App\Enums\PagePreference;
use App\Enums\PermissionName;
use App\Models\ChoirBook;
use App\Models\ChoirBookPiece;
use App\Models\MusicLibraryEntry;
use App\Models\User;
use App\Support\ChoirBookPdf;
use App\Support\MusicLibraryMedia;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mpdf\Mpdf;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Storage::fake();
    Storage::fake(MusicLibraryMedia::DISK);
});

function copiesManager(): User
{
    return User::factory()->create()->givePermissionTo(PermissionName::ManageChoirBook->value);
}

function copiesBookProps(ChoirBook $book): array
{
    return [
        'choirBookId' => $book->id,
        'name' => $book->name,
        'sortKey' => $book->sort_key,
        'semanticVersion' => $book->semantic_version,
        'date' => $book->date->format('Y-m-d'),
        'targetCopies' => $book->target_copies,
    ];
}

function copiesFixturePdf(int $pages): string
{
    $mpdf = new Mpdf(['tempDir' => storage_path('framework/cache/mpdf')]);

    foreach (range(1, $pages) as $page) {
        $page === 1 ? null : $mpdf->AddPage();
        $mpdf->WriteHTML("Fixture page {$page}");
    }

    return $mpdf->OutputBinaryData();
}

/**
 * @return array<int, string>
 */
function copiesPdfPageTexts(string $pdf): array
{
    $file = tempnam(sys_get_temp_dir(), 'pdfcopies');
    file_put_contents($file, $pdf);

    try {
        $count = (new Mpdf(['tempDir' => storage_path('framework/cache/mpdf')]))->setSourceFile($file);
        $texts = [];

        foreach (range(1, $count) as $page) {
            $texts[$page] = (string) shell_exec('pdftotext -f '.$page.' -l '.$page.' -layout '.escapeshellarg($file).' -');
        }

        return $texts;
    } finally {
        unlink($file);
    }
}

/**
 * @param  array<int, string>  $texts
 * @return list<int>
 */
function copiesPagesContaining(array $texts, string $needle): array
{
    return collect($texts)
        ->filter(fn (string $text): bool => str_contains($text, $needle) && ! str_contains($text, 'Contents'))
        ->keys()
        ->map(fn (int|string $page): int => (int) $page)
        ->values()
        ->all();
}

function copiesLeafMate(int $page): int
{
    return $page % 2 === 1 ? $page + 1 : $page - 1;
}

test('managers can set copies when adding and editing a piece', function () {
    $book = ChoirBook::factory()->create();

    Livewire::actingAs(copiesManager())->test('choir-book.book', copiesBookProps($book))
        ->set('pieceType', 'header')
        ->set('headerTitle', 'Kontakion')
        ->set('headerContent', 'On this day.')
        ->set('copies', 3)
        ->call('addPiece')
        ->assertHasNoErrors()
        ->assertSet('copies', 1);

    $piece = ChoirBookPiece::first();
    expect($piece->copies)->toBe(3);

    Livewire::actingAs(copiesManager())->test('choir-book.book', copiesBookProps($book))
        ->call('toggle')
        ->assertSee('×3')
        ->call('editPiece', $piece->id)
        ->assertSet('editCopies', 3)
        ->set('editCopies', 2)
        ->call('updatePiece', $piece->id)
        ->assertHasNoErrors();

    expect($piece->fresh()->copies)->toBe(2);
});

test('copies must be at least one', function () {
    $book = ChoirBook::factory()->create();
    $piece = ChoirBookPiece::factory()->header()->for($book)->create();

    Livewire::actingAs(copiesManager())->test('choir-book.book', copiesBookProps($book))
        ->set('pieceType', 'header')
        ->set('headerTitle', 'Bad copies')
        ->set('headerContent', 'Nope')
        ->set('copies', 0)
        ->call('addPiece')
        ->assertHasErrors(['copies' => 'min']);

    Livewire::actingAs(copiesManager())->test('choir-book.book', copiesBookProps($book))
        ->call('editPiece', $piece->id)
        ->set('editCopies', 0)
        ->call('updatePiece', $piece->id)
        ->assertHasErrors(['editCopies' => 'min']);
});

test('the pdf repeats a piece once for each copy', function () {
    $book = ChoirBook::factory()->create();
    ChoirBookPiece::factory()->header()->create([
        'choir_book_id' => $book->id,
        'position' => 1,
        'page_preference' => null,
        'copies' => 2,
        'data' => ['title' => 'REPEATME', 'content' => 'Library copy'],
        'exclude_from_toc' => true,
    ]);

    $pages = copiesPagesContaining(copiesPdfPageTexts((new ChoirBookPdf($book))->render()), 'REPEATME');

    expect($pages)->toHaveCount(2);
});

test('every copy of a piece starts on the same side of the leaf', function () {
    $book = ChoirBook::factory()->create();
    ChoirBookPiece::factory()->header()->recto()->create([
        'choir_book_id' => $book->id,
        'position' => 1,
        'copies' => 2,
        'data' => ['title' => 'RECTOCOPY', 'content' => 'Same side'],
        'exclude_from_toc' => true,
    ]);

    $rectoPages = copiesPagesContaining(copiesPdfPageTexts((new ChoirBookPdf($book))->render()), 'RECTOCOPY');

    expect($rectoPages)->toHaveCount(2)
        ->and($rectoPages[0] % 2)->toBe($rectoPages[1] % 2)
        ->and($rectoPages[0] % 2)->toBe(1);

    $versoBook = ChoirBook::factory()->create();
    ChoirBookPiece::factory()->header()->verso()->create([
        'choir_book_id' => $versoBook->id,
        'position' => 1,
        'copies' => 2,
        'data' => ['title' => 'VERSOCOPY', 'content' => 'Same side'],
        'exclude_from_toc' => true,
    ]);

    $versoPages = copiesPagesContaining(copiesPdfPageTexts((new ChoirBookPdf($versoBook))->render()), 'VERSOCOPY');

    expect($versoPages)->toHaveCount(2)
        ->and($versoPages[0] % 2)->toBe($versoPages[1] % 2)
        ->and($versoPages[0] % 2)->toBe(0);
});

test('a piece with more than one copy never shares a leaf with another piece', function () {
    $book = ChoirBook::factory()->create();
    ChoirBookPiece::factory()->header()->create([
        'choir_book_id' => $book->id,
        'position' => 1,
        'page_preference' => null,
        'copies' => 1,
        'data' => ['title' => 'BEFORELEAF', 'content' => 'Neighbor'],
        'exclude_from_toc' => true,
    ]);
    ChoirBookPiece::factory()->header()->create([
        'choir_book_id' => $book->id,
        'position' => 2,
        'page_preference' => null,
        'copies' => 2,
        'data' => ['title' => 'MIDLEAF', 'content' => 'Borrowed'],
        'exclude_from_toc' => true,
    ]);
    ChoirBookPiece::factory()->header()->create([
        'choir_book_id' => $book->id,
        'position' => 3,
        'page_preference' => null,
        'copies' => 1,
        'data' => ['title' => 'AFTERLEAF', 'content' => 'Neighbor'],
        'exclude_from_toc' => true,
    ]);

    $texts = copiesPdfPageTexts((new ChoirBookPdf($book))->render());
    $copyPages = copiesPagesContaining($texts, 'MIDLEAF');

    expect($copyPages)->toHaveCount(2);

    foreach ($copyPages as $page) {
        $mate = copiesLeafMate($page);
        $mateText = $texts[$mate] ?? '';

        expect($mateText)->not->toContain('BEFORELEAF')
            ->and($mateText)->not->toContain('AFTERLEAF')
            ->and($mateText)->not->toContain('MIDLEAF');
    }
});

test('music copies keep the same recto verso layout', function () {
    $book = ChoirBook::factory()->create();
    $entry = MusicLibraryEntry::factory()->create(['sheet_music_pdf_path' => 'scores/copies.pdf']);
    Storage::disk(MusicLibraryMedia::DISK)->put('scores/copies.pdf', copiesFixturePdf(2));

    ChoirBookPiece::factory()->musicLibrary()->create([
        'choir_book_id' => $book->id,
        'position' => 1,
        'page_preference' => PagePreference::Recto,
        'copies' => 2,
        'data' => ['music_library_entry_id' => $entry->id],
        'exclude_from_toc' => true,
    ]);

    $texts = copiesPdfPageTexts((new ChoirBookPdf($book))->render());
    $firstPages = copiesPagesContaining($texts, 'Fixture page 1');
    $secondPages = copiesPagesContaining($texts, 'Fixture page 2');

    expect($firstPages)->toHaveCount(2)
        ->and($secondPages)->toHaveCount(2)
        ->and($firstPages[0] % 2)->toBe(1)
        ->and($firstPages[1] % 2)->toBe(1)
        ->and($secondPages[0])->toBe($firstPages[0] + 1)
        ->and($secondPages[1])->toBe($firstPages[1] + 1);
});
