<?php

use App\Enums\ChoirBookPieceType;
use App\Enums\PagePreference;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\ChoirBook;
use App\Models\ChoirBookPiece;
use App\Models\MusicLibraryEntry;
use App\Models\TextLibraryEntry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function choirBookManager(): User
{
    return User::factory()->create()->givePermissionTo(PermissionName::ManageChoirBook->value);
}

test('only users with the permission (or admins) can open choir books', function () {
    $this->get(route('admin.choir-books'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())->get(route('admin.choir-books'))->assertForbidden();
    $this->actingAs(choirBookManager())->get(route('admin.choir-books'))->assertOk()->assertSee('Choir Books');
    $this->actingAs(User::factory()->create()->assignRole(RoleName::Admin))
        ->get(route('admin.choir-books'))->assertOk();
});

test('the sidebar link only shows for users who can manage choir books', function () {
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertDontSee(route('admin.choir-books'));
    $this->actingAs(choirBookManager())->get(route('dashboard'))->assertSee(route('admin.choir-books'));
});

test('managers can add choir books', function () {
    $manager = choirBookManager();

    Livewire::actingAs($manager)->test('pages::choir-books')
        ->set('name', 'Easter Book')
        ->set('sortKey', 'a-easter')
        ->call('addChoirBook')
        ->assertHasNoErrors();

    $book = ChoirBook::firstWhere('name', 'Easter Book');
    expect($book)->not->toBeNull();
    expect($book->sort_key)->toBe('a-easter');
    expect($book->semantic_version)->toBe('1.0.0');
    expect($book->date->toDateString())->toBe(now()->toDateString());
    expect($book->target_copies)->toBe(50);
});

test('managers can edit choir books', function () {
    $manager = choirBookManager();
    $book = ChoirBook::factory()->create(['name' => 'Old Name']);

    Livewire::actingAs($manager)->test('choir-book.book', [
        'choirBookId' => $book->id,
        'name' => $book->name,
        'sortKey' => $book->sort_key,
        'semanticVersion' => $book->semantic_version,
        'date' => $book->date->format('Y-m-d'),
        'targetCopies' => $book->target_copies,
    ])
        ->call('edit')
        ->set('editName', 'New Name')
        ->set('editSemanticVersion', '2.0.0')
        ->call('updateChoirBook')
        ->assertSet('name', 'New Name')
        ->assertSet('semanticVersion', '2.0.0');

    expect($book->fresh()->name)->toBe('New Name');
    expect($book->fresh()->semantic_version)->toBe('2.0.0');
});

test('managers can publish and unpublish a choir book', function () {
    $book = ChoirBook::factory()->create();
    $props = [
        'choirBookId' => $book->id,
        'name' => $book->name,
        'sortKey' => $book->sort_key,
        'semanticVersion' => $book->semantic_version,
        'date' => $book->date->format('Y-m-d'),
        'targetCopies' => $book->target_copies,
    ];

    expect($book->published)->toBeFalse();

    Livewire::actingAs(choirBookManager())->test('choir-book.book', $props)
        ->call('edit')
        ->assertSet('editPublished', false)
        ->set('editPublished', true)
        ->call('updateChoirBook')
        ->assertHasNoErrors()
        ->assertSet('published', true);

    expect($book->fresh()->published)->toBeTrue();

    Livewire::actingAs(choirBookManager())->test('choir-book.book', [...$props, 'published' => true])
        ->call('edit')
        ->assertSet('editPublished', true)
        ->set('editPublished', false)
        ->call('updateChoirBook');

    expect($book->fresh()->published)->toBeFalse();
});

test('managers can set and clear a subtitle and instructions', function () {
    $book = ChoirBook::factory()->create();
    $props = [
        'choirBookId' => $book->id,
        'name' => $book->name,
        'sortKey' => $book->sort_key,
        'semanticVersion' => $book->semantic_version,
        'date' => $book->date->format('Y-m-d'),
        'targetCopies' => $book->target_copies,
    ];

    Livewire::actingAs(choirBookManager())->test('choir-book.book', $props)
        ->call('edit')
        ->set('editSubtitle', 'Holy Week')
        ->set('editInstructions', "Stand.\n\nSit.")
        ->call('updateChoirBook')
        ->assertHasNoErrors()
        ->assertSet('subtitle', 'Holy Week')
        ->assertSet('instructions', "Stand.\n\nSit.");

    expect($book->fresh()->subtitle)->toBe('Holy Week')
        ->and($book->fresh()->instructions)->toBe("Stand.\n\nSit.");

    Livewire::actingAs(choirBookManager())->test('choir-book.book', $props)
        ->call('edit')
        ->assertSet('editSubtitle', 'Holy Week')
        ->set('editSubtitle', '')
        ->set('editInstructions', '')
        ->call('updateChoirBook');

    expect($book->fresh()->subtitle)->toBeNull()
        ->and($book->fresh()->instructions)->toBeNull();
});

test('edit form properly initializes with current values when opened multiple times', function () {
    $manager = choirBookManager();
    $book = ChoirBook::factory()->create([
        'name' => 'Original',
        'sort_key' => 'original-key',
        'semantic_version' => '1.0.0',
    ]);

    $component = Livewire::actingAs($manager)->test('choir-book.book', [
        'choirBookId' => $book->id,
        'name' => $book->name,
        'sortKey' => $book->sort_key,
        'semanticVersion' => $book->semantic_version,
        'date' => $book->date->format('Y-m-d'),
        'targetCopies' => $book->target_copies,
    ]);

    $component->call('edit')
        ->assertSet('editName', 'Original')
        ->assertSet('editSortKey', 'original-key')
        ->assertSet('editSemanticVersion', '1.0.0')
        ->set('editName', 'Updated')
        ->set('editSortKey', 'updated-key')
        ->call('updateChoirBook')
        ->assertSet('name', 'Updated')
        ->assertSet('sortKey', 'updated-key');

    $book->refresh();
    expect($book->name)->toBe('Updated');
    expect($book->sort_key)->toBe('updated-key');

    $component->call('edit')
        ->assertSet('editName', 'Updated')
        ->assertSet('editSortKey', 'updated-key')
        ->assertSet('editSemanticVersion', '1.0.0');
});

test('managers can delete choir books', function () {
    $manager = choirBookManager();
    $book = ChoirBook::factory()->create();

    Livewire::actingAs($manager)->test('choir-book.book', [
        'choirBookId' => $book->id,
        'name' => $book->name,
        'sortKey' => $book->sort_key,
        'semanticVersion' => $book->semantic_version,
        'date' => $book->date->format('Y-m-d'),
        'targetCopies' => $book->target_copies,
    ])
        ->call('deleteChoirBook')
        ->assertDispatched('choir-book-deleted');

    expect(ChoirBook::count())->toBe(0);
});

test('managers can add header pieces', function () {
    $manager = choirBookManager();
    $book = ChoirBook::factory()->create();

    Livewire::actingAs($manager)->test('choir-book.book', [
        'choirBookId' => $book->id,
        'name' => $book->name,
        'sortKey' => $book->sort_key,
        'semanticVersion' => $book->semantic_version,
        'date' => $book->date->format('Y-m-d'),
        'targetCopies' => $book->target_copies,
    ])
        ->set('pieceType', 'header')
        ->set('headerTitle', 'Introduction')
        ->set('headerContent', 'This is the intro text.')
        ->call('addPiece')
        ->assertHasNoErrors();

    $piece = ChoirBookPiece::first();
    expect($piece->type)->toBe(ChoirBookPieceType::Header);
    expect($piece->data['title'])->toBe('Introduction');
    expect($piece->data['content'])->toBe('This is the intro text.');
    expect($piece->position)->toBe(1);
});

test('managers can add text library pieces', function () {
    $manager = choirBookManager();
    $book = ChoirBook::factory()->create();
    $textEntry = TextLibraryEntry::factory()->create();

    Livewire::actingAs($manager)->test('choir-book.book', [
        'choirBookId' => $book->id,
        'name' => $book->name,
        'sortKey' => $book->sort_key,
        'semanticVersion' => $book->semantic_version,
        'date' => $book->date->format('Y-m-d'),
        'targetCopies' => $book->target_copies,
    ])
        ->set('pieceType', 'text_library')
        ->set('textLibraryEntryId', (string) $textEntry->id)
        ->set('pagePreference', 'recto')
        ->call('addPiece')
        ->assertHasNoErrors();

    $piece = ChoirBookPiece::first();
    expect($piece->type)->toBe(ChoirBookPieceType::TextLibrary);
    expect($piece->data['text_library_entry_id'])->toBe($textEntry->id);
    expect($piece->page_preference)->toBe(PagePreference::Recto);
});

test('managers can add music library pieces with page range', function () {
    $manager = choirBookManager();
    $book = ChoirBook::factory()->create();
    $musicEntry = MusicLibraryEntry::factory()->create();

    Livewire::actingAs($manager)->test('choir-book.book', [
        'choirBookId' => $book->id,
        'name' => $book->name,
        'sortKey' => $book->sort_key,
        'semanticVersion' => $book->semantic_version,
        'date' => $book->date->format('Y-m-d'),
        'targetCopies' => $book->target_copies,
    ])
        ->set('pieceType', 'music_library')
        ->set('musicLibraryEntryId', (string) $musicEntry->id)
        ->set('pageStart', '5')
        ->set('pageEnd', '10')
        ->set('pagePreference', 'verso')
        ->call('addPiece')
        ->assertHasNoErrors();

    $piece = ChoirBookPiece::first();
    expect($piece->type)->toBe(ChoirBookPieceType::MusicLibrary);
    expect($piece->data['music_library_entry_id'])->toBe($musicEntry->id);
    expect($piece->data['page_start'])->toBe(5);
    expect($piece->data['page_end'])->toBe(10);
    expect($piece->page_preference)->toBe(PagePreference::Verso);
});

test('managers can edit pieces', function () {
    $manager = choirBookManager();
    $book = ChoirBook::factory()->create();
    $piece = ChoirBookPiece::factory()->header()->for($book)->create();

    Livewire::actingAs($manager)->test('choir-book.book', [
        'choirBookId' => $book->id,
        'name' => $book->name,
        'sortKey' => $book->sort_key,
        'semanticVersion' => $book->semantic_version,
        'date' => $book->date->format('Y-m-d'),
        'targetCopies' => $book->target_copies,
    ])
        ->call('editPiece', $piece->id)
        ->set('editHeaderTitle', 'Updated Title')
        ->set('editHeaderContent', 'Updated content.')
        ->call('updatePiece', $piece->id)
        ->assertHasNoErrors();

    $piece->refresh();
    expect($piece->data['title'])->toBe('Updated Title');
    expect($piece->data['content'])->toBe('Updated content.');
});

test('managers can edit piece position (sort key)', function () {
    $manager = choirBookManager();
    $book = ChoirBook::factory()->create();
    $piece1 = ChoirBookPiece::factory()->header()->for($book)->create(['position' => 1]);
    $piece2 = ChoirBookPiece::factory()->header()->for($book)->create(['position' => 2]);
    $piece3 = ChoirBookPiece::factory()->header()->for($book)->create(['position' => 3]);

    Livewire::actingAs($manager)->test('choir-book.book', [
        'choirBookId' => $book->id,
        'name' => $book->name,
        'semanticVersion' => $book->semantic_version,
        'date' => $book->date->format('Y-m-d'),
        'targetCopies' => $book->target_copies,
    ])
        ->call('editPiece', $piece3->id)
        ->set('editPosition', '1')
        ->call('updatePiece', $piece3->id)
        ->assertHasNoErrors();

    expect($piece3->fresh()->position)->toBe(1);
    expect($piece1->fresh()->position)->toBe(2);
    expect($piece2->fresh()->position)->toBe(3);
});

test('managers can delete pieces', function () {
    $manager = choirBookManager();
    $book = ChoirBook::factory()->create();
    $piece = ChoirBookPiece::factory()->for($book)->create();

    Livewire::actingAs($manager)->test('choir-book.book', [
        'choirBookId' => $book->id,
        'name' => $book->name,
        'sortKey' => $book->sort_key,
        'semanticVersion' => $book->semantic_version,
        'date' => $book->date->format('Y-m-d'),
        'targetCopies' => $book->target_copies,
    ])
        ->call('deletePiece', $piece->id)
        ->assertDispatched('piece-deleted');

    expect(ChoirBookPiece::count())->toBe(0);
});

test('managers can reorder pieces with up and down', function () {
    $manager = choirBookManager();
    $book = ChoirBook::factory()->create();
    $piece1 = ChoirBookPiece::factory()->for($book)->create(['position' => 1]);
    $piece2 = ChoirBookPiece::factory()->for($book)->create(['position' => 2]);
    $piece3 = ChoirBookPiece::factory()->for($book)->create(['position' => 3]);

    $component = Livewire::actingAs($manager)->test('choir-book.book', [
        'choirBookId' => $book->id,
        'name' => $book->name,
        'sortKey' => $book->sort_key,
        'semanticVersion' => $book->semantic_version,
        'date' => $book->date->format('Y-m-d'),
        'targetCopies' => $book->target_copies,
    ]);

    $component->call('movePieceDown', $piece1->id);
    expect($piece1->fresh()->position)->toBe(2);
    expect($piece2->fresh()->position)->toBe(1);

    $component->call('movePieceUp', $piece3->id);
    expect($piece3->fresh()->position)->toBe(2);
    expect($piece1->fresh()->position)->toBe(3);
});

function insertHeaderPiece(ChoirBook $book, int $anchorId, string $placement, string $title): void
{
    Livewire::actingAs(choirBookManager())->test('choir-book.book', [
        'choirBookId' => $book->id,
        'name' => $book->name,
        'sortKey' => $book->sort_key,
        'semanticVersion' => $book->semantic_version,
        'date' => $book->date->format('Y-m-d'),
        'targetCopies' => $book->target_copies,
    ])
        ->call('startAddPiece', $anchorId, $placement)
        ->set('pieceType', 'header')
        ->set('headerTitle', $title)
        ->set('headerContent', 'Content')
        ->call('addPiece')
        ->assertHasNoErrors();
}

function pieceTitlesInOrder(ChoirBook $book): array
{
    return ChoirBookPiece::query()
        ->where('choir_book_id', $book->id)
        ->orderBy('position')
        ->get()
        ->map(fn (ChoirBookPiece $piece) => $piece->data['title'])
        ->all();
}

test('managers can add a piece before or after an existing piece', function () {
    $book = ChoirBook::factory()->create();
    $pieces = collect(['A', 'B', 'C'])->map(fn (string $title, int $index) => ChoirBookPiece::factory()->for($book)->create([
        'position' => $index + 1,
        'type' => ChoirBookPieceType::Header,
        'data' => ['title' => $title, 'content' => 'x'],
    ]));

    insertHeaderPiece($book, $pieces[1]->id, 'before', 'Before B');
    expect(pieceTitlesInOrder($book))->toBe(['A', 'Before B', 'B', 'C']);

    insertHeaderPiece($book, $pieces[2]->id, 'after', 'After C');
    expect(pieceTitlesInOrder($book))->toBe(['A', 'Before B', 'B', 'C', 'After C']);

    insertHeaderPiece($book, $pieces[0]->id, 'before', 'First');
    expect(pieceTitlesInOrder($book))->toBe(['First', 'A', 'Before B', 'B', 'C', 'After C']);
});

test('inserting only shifts pieces in the same choir book', function () {
    $book = ChoirBook::factory()->create();
    $otherBook = ChoirBook::factory()->create();
    $anchor = ChoirBookPiece::factory()->for($book)->create(['position' => 1, 'type' => ChoirBookPieceType::Header, 'data' => ['title' => 'A', 'content' => 'x']]);
    $other = ChoirBookPiece::factory()->for($otherBook)->create(['position' => 1]);

    insertHeaderPiece($book, $anchor->id, 'before', 'New');

    expect($other->fresh()->position)->toBe(1);
});

test('an anchor piece from another choir book is rejected', function () {
    $book = ChoirBook::factory()->create();
    $foreignPiece = ChoirBookPiece::factory()->for(ChoirBook::factory()->create())->create();

    Livewire::actingAs(choirBookManager())->test('choir-book.book', [
        'choirBookId' => $book->id,
        'name' => $book->name,
        'sortKey' => $book->sort_key,
        'semanticVersion' => $book->semantic_version,
        'date' => $book->date->format('Y-m-d'),
        'targetCopies' => $book->target_copies,
    ])->call('startAddPiece', $foreignPiece->id, 'after')->assertNotFound();
});

test('mutations are forbidden without the permission', function () {
    $user = User::factory()->create();
    $book = ChoirBook::factory()->create();
    $piece = ChoirBookPiece::factory()->for($book)->create();

    $calls = [
        ['deleteChoirBook'],
        ['updateChoirBook'],
        ['addPiece'],
        ['startAddPiece', $piece->id, 'before'],
        ['deletePiece', $piece->id],
        ['updatePiece', $piece->id],
        ['movePieceUp', $piece->id],
        ['movePieceDown', $piece->id],
    ];

    foreach ($calls as $call) {
        Livewire::actingAs($user)->test('choir-book.book', [
            'choirBookId' => $book->id,
            'name' => $book->name,
            'sortKey' => $book->sort_key,
            'semanticVersion' => $book->semantic_version,
            'date' => $book->date->format('Y-m-d'),
            'targetCopies' => $book->target_copies,
        ])->call(...$call)->assertForbidden();
    }
});

test('deleting a choir book cascades to pieces', function () {
    $book = ChoirBook::factory()->create();
    ChoirBookPiece::factory()->for($book)->count(3)->create();

    expect(ChoirBookPiece::count())->toBe(3);

    $book->delete();

    expect(ChoirBookPiece::count())->toBe(0);
});

test('admin role bypasses permission checks', function () {
    $admin = User::factory()->create()->assignRole(RoleName::Admin);

    $this->actingAs($admin)->get(route('admin.choir-books'))->assertOk();

    Livewire::actingAs($admin)->test('pages::choir-books')
        ->set('name', 'Admin Book')
        ->set('sortKey', 'a-admin')
        ->call('addChoirBook')
        ->assertHasNoErrors();

    expect(ChoirBook::where('name', 'Admin Book')->exists())->toBeTrue();
});

test('piece data is stored correctly for each type', function () {
    $book = ChoirBook::factory()->create();

    $headerPiece = ChoirBookPiece::factory()->header()->for($book)->create();
    expect($headerPiece->data)->toHaveKeys(['title', 'content']);

    $textPiece = ChoirBookPiece::factory()->textLibrary()->for($book)->create();
    expect($textPiece->data)->toHaveKey('text_library_entry_id');

    $musicPiece = ChoirBookPiece::factory()->musicLibrary()->for($book)->create();
    expect($musicPiece->data)->toHaveKey('music_library_entry_id');
});

test('page preference is nullable', function () {
    $book = ChoirBook::factory()->create();
    $piece = ChoirBookPiece::factory()->for($book)->create(['page_preference' => null]);

    expect($piece->page_preference)->toBeNull();
});

test('choir books are ordered by sort key then name', function () {
    ChoirBook::factory()->create(['sort_key' => 'b', 'name' => 'Second']);
    ChoirBook::factory()->create(['sort_key' => 'c', 'name' => 'Third']);
    ChoirBook::factory()->create(['sort_key' => 'a', 'name' => 'First']);

    $books = Livewire::actingAs(choirBookManager())->test('pages::choir-books')->get('choirBooks');

    expect($books->pluck('name')->all())->toBe(['First', 'Second', 'Third']);
});

test('sort key is required when adding a choir book', function () {
    Livewire::actingAs(choirBookManager())->test('pages::choir-books')
        ->set('name', 'No Key')
        ->call('addChoirBook')
        ->assertHasErrors(['sortKey' => 'required']);
});

test('managers can edit the choir book sort key', function () {
    $book = ChoirBook::factory()->create(['sort_key' => 'old']);

    Livewire::actingAs(choirBookManager())->test('choir-book.book', [
        'choirBookId' => $book->id,
        'name' => $book->name,
        'sortKey' => $book->sort_key,
        'semanticVersion' => $book->semantic_version,
        'date' => $book->date->format('Y-m-d'),
        'targetCopies' => $book->target_copies,
    ])
        ->call('edit')
        ->assertSet('editSortKey', 'old')
        ->set('editSortKey', 'new')
        ->call('updateChoirBook')
        ->assertHasNoErrors()
        ->assertSet('sortKey', 'new');

    expect($book->fresh()->sort_key)->toBe('new');
});

test('the piece picker narrows from book to chapter to entries', function () {
    $entry = TextLibraryEntry::factory()->create();
    $other = TextLibraryEntry::factory()->create();
    $book = ChoirBook::factory()->create();

    $component = Livewire::actingAs(choirBookManager())->test('choir-book.book', [
        'choirBookId' => $book->id,
        'name' => $book->name,
        'sortKey' => $book->sort_key,
        'semanticVersion' => $book->semantic_version,
        'date' => $book->date->format('Y-m-d'),
        'targetCopies' => $book->target_copies,
    ])
        ->set('pieceType', 'text_library')
        ->set('selectedLibraryBookId', (string) $entry->chapter->music_library_book_id)
        ->set('selectedChapterId', (string) $entry->chapter->id)
        ->set('textLibraryEntryId', (string) $entry->id);

    $ids = $component->instance()->entriesFor('text_library', (string) $entry->chapter->id)->pluck('id');
    expect($ids->all())->toContain($entry->id)->not->toContain($other->id);

    $component->set('selectedLibraryBookId', '')
        ->assertSet('selectedChapterId', '')
        ->assertSet('textLibraryEntryId', '');
});

test('pieces accessor methods return correct entries', function () {
    $textEntry = TextLibraryEntry::factory()->create();
    $musicEntry = MusicLibraryEntry::factory()->create();
    $book = ChoirBook::factory()->create();

    $textPiece = ChoirBookPiece::factory()->for($book)->create([
        'type' => ChoirBookPieceType::TextLibrary,
        'data' => ['text_library_entry_id' => $textEntry->id],
    ]);

    $musicPiece = ChoirBookPiece::factory()->for($book)->create([
        'type' => ChoirBookPieceType::MusicLibrary,
        'data' => ['music_library_entry_id' => $musicEntry->id],
    ]);

    expect($textPiece->text_library_entry->id)->toBe($textEntry->id);
    expect($musicPiece->music_library_entry->id)->toBe($musicEntry->id);
    expect($textPiece->music_library_entry)->toBeNull();
    expect($musicPiece->text_library_entry)->toBeNull();
});

test('an open choir book renders compact pieces and preselects the edit picker', function () {
    $entry = MusicLibraryEntry::factory()->create();
    $book = ChoirBook::factory()->create();
    $piece = ChoirBookPiece::factory()->for($book)->create([
        'type' => ChoirBookPieceType::MusicLibrary,
        'data' => ['music_library_entry_id' => $entry->id],
    ]);

    Livewire::actingAs(choirBookManager())->test('choir-book.book', [
        'choirBookId' => $book->id,
        'name' => $book->name,
        'sortKey' => $book->sort_key,
        'semanticVersion' => $book->semantic_version,
        'date' => $book->date->format('Y-m-d'),
        'targetCopies' => $book->target_copies,
    ])
        ->call('toggle')
        ->assertSee($entry->name)
        ->call('editPiece', $piece->id)
        ->assertSet('editSelectedChapterId', (string) $entry->chapter->id)
        ->assertSet('editSelectedLibraryBookId', (string) $entry->chapter->music_library_book_id);
});
