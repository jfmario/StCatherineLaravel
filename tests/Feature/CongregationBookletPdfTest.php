<?php

use App\Enums\PermissionName;
use App\Enums\Speaker;
use App\Enums\TextComponentType;
use App\Jobs\GenerateCongregationBookletPdf;
use App\Models\CongregationBooklet;
use App\Models\CongregationBookletEntry;
use App\Models\TextComponent;
use App\Models\TextLibraryEntry;
use App\Models\User;
use App\Support\CongregationBookletPdf;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mpdf\Mpdf;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Storage::fake();
});

function bookletPdfManager(): User
{
    return User::factory()->create()->givePermissionTo(PermissionName::ManageCongregationBooklet->value);
}

/**
 * @return array<string, mixed>
 */
function bookletPdfProps(CongregationBooklet $booklet): array
{
    return [
        'congregationBookletId' => $booklet->id,
        'name' => $booklet->name,
        'sortKey' => $booklet->sort_key,
        'semanticVersion' => $booklet->semantic_version,
        'date' => $booklet->date->format('Y-m-d'),
    ];
}

function bookletPdfPageCount(string $pdf): int
{
    $file = tempnam(sys_get_temp_dir(), 'booklet');
    file_put_contents($file, $pdf);

    try {
        return (new Mpdf(['tempDir' => storage_path('framework/cache/mpdf')]))->setSourceFile($file);
    } finally {
        unlink($file);
    }
}

test('generating a pdf is forbidden without the permission and queues the job otherwise', function () {
    Queue::fake();
    $booklet = CongregationBooklet::factory()->create();

    Livewire::actingAs(User::factory()->create())
        ->test('congregation-booklet.booklet', bookletPdfProps($booklet))
        ->call('generatePdf')
        ->assertForbidden();

    Queue::assertNothingPushed();

    Livewire::actingAs(bookletPdfManager())
        ->test('congregation-booklet.booklet', bookletPdfProps($booklet))
        ->call('generatePdf');

    Queue::assertPushed(GenerateCongregationBookletPdf::class, fn (GenerateCongregationBookletPdf $job): bool => $job->congregationBooklet->is($booklet));
    expect(Cache::has(CongregationBookletPdf::generatingKey($booklet)))->toBeTrue();
});

test('the job stores the pdf and clears the generating flag', function () {
    $booklet = CongregationBooklet::factory()->create(['name' => 'Pascha Booklet']);
    Cache::put(CongregationBookletPdf::generatingKey($booklet), true);

    GenerateCongregationBookletPdf::dispatchSync($booklet);

    Storage::assertExists('congregation-booklets/pascha-booklet.pdf');
    $pdf = Storage::get('congregation-booklets/pascha-booklet.pdf');

    expect($pdf)->toStartWith('%PDF')
        ->and(bookletPdfPageCount($pdf))->toBe(8)
        ->and(Cache::has(CongregationBookletPdf::generatingKey($booklet)))->toBeFalse();
});

test('front matter stays four pages and content is padded to a multiple of four', function () {
    $empty = CongregationBooklet::factory()->create(['description' => "For the feast.\n\nBring a candle."]);

    expect(bookletPdfPageCount((new CongregationBookletPdf($empty))->render()))->toBe(8);

    $booklet = CongregationBooklet::factory()->create();
    CongregationBookletEntry::factory()->plainText()->create([
        'congregation_booklet_id' => $booklet->id,
        'position' => 1,
        'data' => ['title' => 'Welcome', 'text' => 'Hello.'],
    ]);

    $short = bookletPdfPageCount((new CongregationBookletPdf($booklet))->render());

    expect($short)->toBe(8)->and($short % 4)->toBe(0);

    $long = CongregationBooklet::factory()->create();
    CongregationBookletEntry::factory()->plainText()->create([
        'congregation_booklet_id' => $long->id,
        'position' => 1,
        'data' => [
            'title' => 'Readings',
            'text' => str_repeat('Lorem ipsum dolor sit amet, consectetur adipiscing elit. ', 400),
        ],
    ]);

    $count = bookletPdfPageCount((new CongregationBookletPdf($long))->render());

    expect($count % 4)->toBe(0)->and($count)->toBeGreaterThan(8);
});

test('entry html includes speakers and omits a library title when requested', function () {
    $library = TextLibraryEntry::factory()->create([
        'name' => 'Litany of Peace',
        'pdf_display_name' => 'Great Litany',
    ]);
    TextComponent::factory()->create([
        'text_library_entry_id' => $library->id,
        'position' => 0,
        'type' => TextComponentType::PrayerResponse,
        'speaker' => Speaker::Priest,
        'text' => 'Peace be with all.',
        'response_speaker' => Speaker::PeopleAndChoir,
        'response_text' => 'And with your spirit.',
    ]);

    $hidden = CongregationBookletEntry::factory()->textLibrary()->create([
        'position' => 1,
        'data' => [
            'text_library_entry_id' => $library->id,
            'show_title' => false,
        ],
    ]);
    $speaker = CongregationBookletEntry::factory()->speakerText()->create([
        'congregation_booklet_id' => $hidden->congregation_booklet_id,
        'position' => 2,
        'data' => [
            'title' => 'Opening',
            'speaker' => Speaker::Reader->value,
            'text' => 'A reading.',
        ],
    ]);
    $texts = TextLibraryEntry::query()->with('components')->whereKey($library->id)->get()->keyBy('id');

    $hiddenHtml = view('pdf.congregation-booklet.entries', [
        'entries' => collect([$hidden->fresh(), $speaker]),
        'texts' => $texts,
    ])->render();

    expect($hiddenHtml)->toContain('Peace be with all.')
        ->toContain('Priest:')
        ->toContain('People/Choir:')
        ->toContain('And with your spirit.')
        ->toContain('Reader:')
        ->toContain('A reading.')
        ->toContain('Opening')
        ->not->toContain('Great Litany')
        ->not->toContain('Litany of Peace');

    $hidden->update(['data' => ['text_library_entry_id' => $library->id, 'show_title' => true]]);

    $shownHtml = view('pdf.congregation-booklet.entries', [
        'entries' => collect([$hidden->fresh()]),
        'texts' => $texts,
    ])->render();

    expect($shownHtml)->toContain('Great Litany')
        ->not->toContain('Litany of Peace');
});

test('styles use 16pt body copy and bold centered entry titles', function () {
    $css = view('pdf.congregation-booklet.styles')->render();

    expect($css)->toMatch('/body \{[^}]*font-size:\s*16pt/')
        ->and($css)->toMatch('/\.entry-title \{[^}]*font-size:\s*16pt[^}]*font-weight:\s*bold[^}]*text-align:\s*center/');
});

test('the pdf can be downloaded once it exists', function () {
    $booklet = CongregationBooklet::factory()->create(['name' => 'Pascha Booklet']);

    Livewire::actingAs(bookletPdfManager())->test('congregation-booklet.booklet', bookletPdfProps($booklet))
        ->assertDontSee('Download PDF')
        ->call('downloadPdf')
        ->assertNotFound();

    Storage::put('congregation-booklets/pascha-booklet.pdf', '%PDF-1.4');

    Livewire::actingAs(bookletPdfManager())->test('congregation-booklet.booklet', bookletPdfProps($booklet))
        ->assertSee('Download PDF')
        ->call('downloadPdf')
        ->assertFileDownloaded('pascha-booklet.pdf');

    Livewire::actingAs(User::factory()->create())->test('congregation-booklet.booklet', bookletPdfProps($booklet))
        ->call('downloadPdf')
        ->assertForbidden();
});
