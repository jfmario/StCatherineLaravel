<?php

use App\Enums\PagePreference;
use App\Enums\PermissionName;
use App\Enums\Speaker;
use App\Enums\TextComponentType;
use App\Jobs\GenerateChoirBookPdf;
use App\Models\ChoirBook;
use App\Models\ChoirBookPiece;
use App\Models\MusicLibraryEntry;
use App\Models\TextComponent;
use App\Models\TextLibraryEntry;
use App\Models\User;
use App\Support\ChoirBookPdf;
use App\Support\MusicLibraryMedia;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mpdf\Mpdf;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Storage::fake();
    Storage::fake(MusicLibraryMedia::DISK);
});

function pdfManager(): User
{
    return User::factory()->create()->givePermissionTo(PermissionName::ManageChoirBook->value);
}

function fixturePdf(int $pages): string
{
    $mpdf = new Mpdf(['tempDir' => storage_path('framework/cache/mpdf')]);

    foreach (range(1, $pages) as $page) {
        $page === 1 ? null : $mpdf->AddPage();
        $mpdf->WriteHTML("Fixture page {$page}");
    }

    return $mpdf->OutputBinaryData();
}

function pdfPageCount(string $pdf): int
{
    $file = tempnam(sys_get_temp_dir(), 'pdftest');
    file_put_contents($file, $pdf);

    try {
        return (new Mpdf(['tempDir' => storage_path('framework/cache/mpdf')]))->setSourceFile($file);
    } finally {
        unlink($file);
    }
}

/**
 * Decompressed page content streams of the pdf that draw an imported page template.
 *
 * @return list<string>
 */
function templatePageStreams(string $pdf): array
{
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $matches);

    return collect($matches[1])
        ->map(fn (string $stream): string|false => @gzuncompress($stream))
        ->filter(fn (string|false $stream): bool => $stream !== false && preg_match('/\/TPL\d+ Do/', $stream) === 1)
        ->values()
        ->all();
}

function musicPiece(ChoirBook $book, int $position, array $data = [], ?PagePreference $preference = null): ChoirBookPiece
{
    $entry = MusicLibraryEntry::factory()->create(['sheet_music_pdf_path' => 'scores/piece-'.$position.'.pdf']);

    return ChoirBookPiece::factory()->musicLibrary()->create([
        'choir_book_id' => $book->id,
        'position' => $position,
        'data' => ['music_library_entry_id' => $entry->id] + $data,
        'page_preference' => $preference,
    ]);
}

test('generating a pdf is forbidden without the permission and queues the job otherwise', function () {
    Queue::fake();
    $book = ChoirBook::factory()->create();

    Livewire::actingAs(User::factory()->create())
        ->test('choir-book.book', ['choirBookId' => $book->id, 'name' => $book->name, 'semanticVersion' => $book->semantic_version, 'date' => $book->date->format('Y-m-d'), 'targetCopies' => $book->target_copies])
        ->call('generatePdf')
        ->assertForbidden();

    Queue::assertNothingPushed();

    Livewire::actingAs(pdfManager())
        ->test('choir-book.book', ['choirBookId' => $book->id, 'name' => $book->name, 'semanticVersion' => $book->semantic_version, 'date' => $book->date->format('Y-m-d'), 'targetCopies' => $book->target_copies])
        ->call('generatePdf');

    Queue::assertPushed(GenerateChoirBookPdf::class, fn ($job) => $job->choirBook->is($book));
    expect(Cache::has(ChoirBookPdf::generatingKey($book)))->toBeTrue();
});

test('the job stores the merged pdf at choir-books/name.pdf and clears the generating flag', function () {
    $book = ChoirBook::factory()->create(['name' => 'Pascha Book']);
    Cache::put(ChoirBookPdf::generatingKey($book), true);

    ChoirBookPiece::factory()->header()->create(['choir_book_id' => $book->id, 'position' => 1, 'page_preference' => null]);
    $music = musicPiece($book, 2, ['page_start' => 2, 'page_end' => 3]);
    ChoirBookPiece::factory()->textLibrary()->create([
        'choir_book_id' => $book->id,
        'position' => 3,
        'page_preference' => null,
        'data' => ['text_library_entry_id' => TextLibraryEntry::factory()->create()->id],
    ]);
    Storage::disk(MusicLibraryMedia::DISK)->put($music->music_library_entry->sheet_music_pdf_path, fixturePdf(3));

    GenerateChoirBookPdf::dispatchSync($book);

    Storage::assertExists('choir-books/pascha-book.pdf');
    $pdf = Storage::get('choir-books/pascha-book.pdf');
    expect($pdf)->toStartWith('%PDF')
        // cover + blank + contents + alignment blank + header + 2 imported pages + text
        ->and(pdfPageCount($pdf))->toBe(8)
        ->and(Cache::has(ChoirBookPdf::generatingKey($book)))->toBeFalse();
});

test('recto pieces start on an odd page by inserting a blank page', function () {
    $book = ChoirBook::factory()->create();
    ChoirBookPiece::factory()->header()->create(['choir_book_id' => $book->id, 'position' => 1, 'page_preference' => null]);
    $music = musicPiece($book, 2, [], PagePreference::Recto);
    Storage::disk(MusicLibraryMedia::DISK)->put($music->music_library_entry->sheet_music_pdf_path, fixturePdf(1));

    $pdf = (new ChoirBookPdf($book))->render();

    // cover, blank after cover, contents, alignment blank, header, alignment blank for recto music, music
    expect(pdfPageCount($pdf))->toBe(7);
});

test('instructions render on a recto page before the contents', function () {
    $book = ChoirBook::factory()->create(['instructions' => 'Please stand.']);
    ChoirBookPiece::factory()->header()->create(['choir_book_id' => $book->id, 'position' => 1, 'page_preference' => null]);

    $pdf = (new ChoirBookPdf($book))->render();

    // cover, blank, instructions, blank (contents is recto), contents, alignment blank, header
    expect(pdfPageCount($pdf))->toBe(7);
});

test('a subtitle does not change the page count and books without instructions are unchanged', function () {
    $book = ChoirBook::factory()->create(['subtitle' => 'Holy Week', 'instructions' => null]);
    ChoirBookPiece::factory()->header()->create(['choir_book_id' => $book->id, 'position' => 1, 'page_preference' => null]);

    // cover, blank, contents, alignment blank, header
    expect(pdfPageCount((new ChoirBookPdf($book))->render()))->toBe(5);
});

test('page numbers on imported music pages are drawn after the imported page so they stay visible', function () {
    $book = ChoirBook::factory()->create();
    ChoirBookPiece::factory()->header()->create(['choir_book_id' => $book->id, 'position' => 1, 'page_preference' => null]);
    $music = musicPiece($book, 2);
    Storage::disk(MusicLibraryMedia::DISK)->put($music->music_library_entry->sheet_music_pdf_path, fixturePdf(1));

    $streams = templatePageStreams((new ChoirBookPdf($book))->render());

    // cover, blank, contents and alignment blank precede content, so the music page is logical page 2
    expect($streams)->toHaveCount(1)
        ->and(strpos($streams[0], '<32> Tj'))->toBeGreaterThan(strpos($streams[0], ' Do'))
        ->and(substr_count($streams[0], '<32> Tj'))->toBe(1);
});

test('a missing music pdf becomes a placeholder page instead of failing the book', function () {
    $book = ChoirBook::factory()->create();
    musicPiece($book, 1);

    // cover, blank after cover, contents, alignment blank, placeholder
    expect(pdfPageCount((new ChoirBookPdf($book))->render()))->toBe(5);
});

test('text entries render speakers to the left followed by a colon', function () {
    $entry = TextLibraryEntry::factory()->create(['name' => 'Litany', 'pdf_display_name' => null]);
    TextComponent::factory()->create([
        'text_library_entry_id' => $entry->id,
        'position' => 0,
        'type' => TextComponentType::PrayerResponse,
        'speaker' => Speaker::Priest,
        'text' => 'Peace be with all.',
        'response_speaker' => Speaker::PeopleAndChoir,
        'response_text' => 'And with your spirit.',
    ]);

    $html = view('pdf.choir-book.text', ['entry' => $entry->load('components')])->render();

    expect($html)->toContain('Litany')
        ->toContain('Priest:')
        ->toContain('Peace be with all.')
        ->toContain('People/Choir:')
        ->toContain('And with your spirit.');
});

test('text entries use pdf display name when present and not empty', function () {
    $entry = TextLibraryEntry::factory()->create([
        'name' => 'Litany of Peace',
        'pdf_display_name' => 'Great Litany',
    ]);

    $html = view('pdf.choir-book.text', ['entry' => $entry])->render();

    expect($html)->toContain('Great Litany')
        ->not->toContain('Litany of Peace');
});

test('text entries use name when pdf display name is null', function () {
    $entry = TextLibraryEntry::factory()->create([
        'name' => 'Litany of Peace',
        'pdf_display_name' => null,
    ]);

    $html = view('pdf.choir-book.text', ['entry' => $entry])->render();

    expect($html)->toContain('Litany of Peace');
});

test('text entries use name when pdf display name is empty string', function () {
    $entry = TextLibraryEntry::factory()->create([
        'name' => 'Litany of Peace',
        'pdf_display_name' => '',
    ]);

    $html = view('pdf.choir-book.text', ['entry' => $entry])->render();

    expect($html)->toContain('Litany of Peace');
});

test('the pdf can be downloaded once it exists', function () {
    $book = ChoirBook::factory()->create(['name' => 'Pascha Book']);
    $props = ['choirBookId' => $book->id, 'name' => $book->name, 'semanticVersion' => $book->semantic_version, 'date' => $book->date->format('Y-m-d'), 'targetCopies' => $book->target_copies];

    Livewire::actingAs(pdfManager())->test('choir-book.book', $props)
        ->assertDontSee('Download PDF')
        ->call('downloadPdf')
        ->assertNotFound();

    Storage::put('choir-books/pascha-book.pdf', fixturePdf(1));

    Livewire::actingAs(pdfManager())->test('choir-book.book', $props)
        ->assertSee('Download PDF')
        ->call('downloadPdf')
        ->assertFileDownloaded('pascha-book.pdf');

    Livewire::actingAs(User::factory()->create())->test('choir-book.book', $props)
        ->call('downloadPdf')
        ->assertForbidden();
});

test('a toc name can be saved on a piece and cleared again', function () {
    $book = ChoirBook::factory()->create();
    $piece = ChoirBookPiece::factory()->header()->create(['choir_book_id' => $book->id, 'position' => 1]);

    $component = Livewire::actingAs(pdfManager())
        ->test('choir-book.book', ['choirBookId' => $book->id, 'name' => $book->name, 'semanticVersion' => $book->semantic_version, 'date' => $book->date->format('Y-m-d'), 'targetCopies' => $book->target_copies])
        ->call('editPiece', $piece->id)
        ->set('editTocName', 'Short Name')
        ->call('updatePiece', $piece->id);

    expect($piece->fresh()->toc_name)->toBe('Short Name');

    $component->call('editPiece', $piece->id)
        ->set('editTocName', '')
        ->call('updatePiece', $piece->id);

    expect($piece->fresh()->toc_name)->toBeNull();
});
