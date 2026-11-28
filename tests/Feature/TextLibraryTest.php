<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\Speaker;
use App\Enums\TextComponentType;
use App\Models\MusicLibraryBook;
use App\Models\MusicLibraryChapter;
use App\Models\TextComponent;
use App\Models\TextLibraryEntry;
use App\Models\User;
use App\Support\TextLibraryMarkdown;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function textManager(): User
{
    return User::factory()->create()->givePermissionTo(PermissionName::ManageTextLibrary->value);
}

function entryEditor(TextLibraryEntry $entry, ?User $user = null)
{
    return Livewire::actingAs($user ?? textManager())->test('text-library.entry', [
        'entryId' => $entry->id,
        'name' => $entry->name,
        'sortKey' => $entry->sort_key,
    ]);
}

test('only users with the permission (or admins) can open the text library', function () {
    $this->get(route('admin.text-library'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())->get(route('admin.text-library'))->assertForbidden();
    $this->actingAs(textManager())->get(route('admin.text-library'))->assertOk()->assertSee('Text Library');
    $this->actingAs(User::factory()->create()->assignRole(RoleName::Admin))
        ->get(route('admin.text-library'))->assertOk();
});

test('the sidebar link only shows for users who can manage the text library', function () {
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertDontSee(route('admin.text-library'));
    $this->actingAs(textManager())->get(route('dashboard'))->assertSee(route('admin.text-library'));
});

test('books and chapters are shared with the music library and entries are separate', function () {
    $book = MusicLibraryBook::factory()->create(['name' => 'Shared Book']);
    $chapter = MusicLibraryChapter::factory()->for($book, 'book')->create(['name' => 'Shared Chapter']);
    TextLibraryEntry::factory()->for($chapter, 'chapter')->create(['name' => 'Text Entry']);

    $manager = textManager();

    Livewire::actingAs($manager)->test('text-library.book', ['bookId' => $book->id, 'name' => $book->name, 'sortKey' => $book->sort_key])
        ->call('toggle')->assertSee('Shared Chapter');

    Livewire::actingAs($manager)->test('text-library.chapter', ['chapterId' => $chapter->id, 'name' => $chapter->name, 'sortKey' => $chapter->sort_key])
        ->call('toggle')->assertSee('Text Entry');

    expect($chapter->entries()->count())->toBe(0);
});

test('managers can add, edit and delete books, chapters and entries', function () {
    $manager = textManager();

    Livewire::actingAs($manager)->test('pages::text-library')
        ->set('name', 'New Book')->set('sortKey', 'a')->call('addBook')->assertHasNoErrors();
    $book = MusicLibraryBook::firstWhere('name', 'New Book');

    $bookComponent = Livewire::actingAs($manager)->test('text-library.book', ['bookId' => $book->id, 'name' => $book->name, 'sortKey' => $book->sort_key])
        ->set('chapterName', 'Ch')->set('chapterSortKey', 'a')->call('addChapter')->assertHasNoErrors()
        ->call('edit')->set('editName', 'Renamed')->call('updateBook')->assertSet('name', 'Renamed');
    $chapter = $book->chapters()->firstOrFail();

    $chapterComponent = Livewire::actingAs($manager)->test('text-library.chapter', ['chapterId' => $chapter->id, 'name' => $chapter->name, 'sortKey' => $chapter->sort_key])
        ->set('entryName', 'Entry')->set('entrySortKey', 'a')->call('addEntry')->assertHasNoErrors();
    $entry = $chapter->textEntries()->firstOrFail();

    entryEditor($entry, $manager)->call('edit')->set('editName', 'Entry 2')->call('updateEntry')->assertSet('name', 'Entry 2');
    entryEditor($entry, $manager)->call('deleteEntry')->assertDispatched('entry-deleted');
    expect(TextLibraryEntry::count())->toBe(0);

    $chapterComponent->call('deleteChapter')->assertDispatched('chapter-deleted');
    $bookComponent->call('deleteBook')->assertDispatched('book-deleted');
    expect(MusicLibraryBook::count())->toBe(0);
});

test('mutations are forbidden without the permission', function () {
    $entry = TextLibraryEntry::factory()->create();
    $user = User::factory()->create();

    entryEditor($entry, $user)->call('edit')->assertForbidden();
    entryEditor($entry, $user)->call('deleteEntry')->assertForbidden();
    entryEditor($entry, $user)->call('addComponent', 'header')->assertForbidden();
    entryEditor($entry, $user)->call('previewMarkdown', '**x**')->assertForbidden();
    Livewire::actingAs($user)->test('text-library.book', ['bookId' => 1, 'name' => 'x', 'sortKey' => 'x'])->call('deleteBook')->assertForbidden();
});

test('deleting a chapter or book cascades to text entries and components', function () {
    $component = TextComponent::factory()->create();

    $component->entry->chapter->delete();

    expect(TextLibraryEntry::count())->toBe(0)->and(TextComponent::count())->toBe(0);
});

test('each component type saves only its own fields in list order', function () {
    $entry = TextLibraryEntry::factory()->create();

    entryEditor($entry)
        ->call('edit')
        ->call('addComponent', TextComponentType::Header->value)
        ->call('addComponent', TextComponentType::PlainText->value)
        ->call('addComponent', TextComponentType::SpeakerText->value)
        ->call('addComponent', TextComponentType::PrayerResponse->value)
        ->set('components.0.text', 'Litany')
        ->set('components.1.text', 'Plain **text**')
        ->set('components.2.text', 'Peace be with you')
        ->set('components.2.speaker', Speaker::Priest->value)
        ->set('components.3.text', 'Let us pray')
        ->set('components.3.speaker', Speaker::DeaconOrPriest->value)
        ->set('components.3.response_text', 'Lord, have mercy')
        ->set('components.3.response_speaker', Speaker::PeopleAndChoir->value)
        ->call('updateEntry')
        ->assertHasNoErrors();

    $components = $entry->components()->get();

    expect($components->pluck('type')->all())->toBe(TextComponentType::cases())
        ->and($components->pluck('position')->all())->toBe([0, 1, 2, 3])
        ->and($components[0]->speaker)->toBeNull()
        ->and($components[1]->speaker)->toBeNull()->and($components[1]->response_text)->toBeNull()
        ->and($components[2]->speaker)->toBe(Speaker::Priest)->and($components[2]->response_speaker)->toBeNull()
        ->and($components[3]->speaker)->toBe(Speaker::DeaconOrPriest)
        ->and($components[3]->response_speaker)->toBe(Speaker::PeopleAndChoir)
        ->and($components[3]->response_text)->toBe('Lord, have mercy');
});

test('speaker and response fields are required for the types that use them', function () {
    $entry = TextLibraryEntry::factory()->create();

    entryEditor($entry)
        ->call('edit')
        ->call('addComponent', TextComponentType::SpeakerText->value)
        ->call('addComponent', TextComponentType::PrayerResponse->value)
        ->set('components.0.text', 'x')
        ->set('components.1.text', 'y')
        ->set('components.1.speaker', 'bogus')
        ->call('updateEntry')
        ->assertHasErrors(['components.0.speaker', 'components.1.speaker', 'components.1.response_speaker', 'components.1.response_text']);

    expect($entry->components()->count())->toBe(0);
});

test('reordering and removal persist only on save', function () {
    $entry = TextLibraryEntry::factory()->create();
    foreach (['A', 'B', 'C'] as $position => $text) {
        TextComponent::factory()->for($entry, 'entry')->create(['text' => $text, 'position' => $position]);
    }

    $editor = entryEditor($entry)->call('edit');
    $keyOf = fn (int $index): string => $editor->get("components.$index.key");

    $editor->call('sortComponent', $keyOf(2), 0)
        ->call('moveComponent', $keyOf(1), 1)
        ->call('removeComponent', $keyOf(2));

    expect($entry->components()->pluck('text')->all())->toBe(['A', 'B', 'C']);

    $editor->call('updateEntry')->assertHasNoErrors();

    expect($entry->components()->pluck('text')->all())->toBe(['C', 'B'])
        ->and(TextComponent::count())->toBe(2);
});

test('forged component ids from another entry are not updated', function () {
    $entry = TextLibraryEntry::factory()->create();
    $other = TextComponent::factory()->create(['text' => 'untouched']);

    entryEditor($entry)
        ->call('edit')
        ->call('addComponent', TextComponentType::PlainText->value)
        ->set('components.0.id', $other->id)
        ->set('components.0.text', 'hijack')
        ->call('updateEntry');

    expect($other->fresh()->text)->toBe('untouched')->and($entry->components()->count())->toBe(1);
});

test('markdown preview and display strip raw html and unsafe links', function () {
    $entry = TextLibraryEntry::factory()->create();
    TextComponent::factory()->for($entry, 'entry')->create(['text' => '**bold** <script>alert(1)</script> [x](javascript:alert(1))']);

    entryEditor($entry)->call('previewMarkdown', '**bold** <script>x</script>')
        ->assertReturned(fn (string $html): bool => str_contains($html, '<strong>bold</strong>') && ! str_contains($html, '<script>'));

    entryEditor($entry)->call('toggle')->assertSeeHtml('<strong>bold</strong>')->assertDontSeeHtml('<script>')->assertDontSeeHtml('javascript:');
});

test('the manage permissions page lists the text library permission', function () {
    $admin = User::factory()->create()->assignRole(RoleName::Admin);

    Livewire::actingAs($admin)
        ->test('pages::manage-permissions')
        ->set('userId', $admin->id)
        ->assertSee(PermissionName::ManageTextLibrary->value, escape: false);
});

test('a component can be added inline between existing ones without the editor', function () {
    $entry = TextLibraryEntry::factory()->create();
    foreach (['A', 'B'] as $position => $text) {
        TextComponent::factory()->for($entry, 'entry')->create(['text' => $text, 'position' => $position]);
    }

    entryEditor($entry)
        ->call('toggle')
        ->call('startInlineAdd', TextComponentType::SpeakerText->value, 1)
        ->assertSet('draftPosition', 1)
        ->set('draft.text', 'Inline')
        ->set('draft.speaker', Speaker::Reader->value)
        ->call('saveInlineAdd')
        ->assertHasNoErrors()
        ->assertSet('draft', null)
        ->assertSee('Inline');

    $components = $entry->components()->get();

    expect($components->pluck('text')->all())->toBe(['A', 'Inline', 'B'])
        ->and($components->pluck('position')->all())->toBe([0, 1, 2])
        ->and($components[1]->speaker)->toBe(Speaker::Reader);
});

test('inline add validates by type, can be cancelled and is permission gated', function () {
    $entry = TextLibraryEntry::factory()->create();

    entryEditor($entry)
        ->call('startInlineAdd', TextComponentType::PrayerResponse->value, 0)
        ->call('saveInlineAdd')
        ->assertHasErrors(['draft.text', 'draft.speaker', 'draft.response_speaker', 'draft.response_text'])
        ->call('cancelInlineAdd')
        ->assertSet('draft', null);

    expect($entry->components()->count())->toBe(0);

    entryEditor($entry, User::factory()->create())->call('startInlineAdd', 'header', 0)->assertForbidden();
    entryEditor($entry, User::factory()->create())->call('saveInlineAdd')->assertForbidden();
});

test('single newlines in markdown render as line breaks', function () {
    expect(TextLibraryMarkdown::toHtml("Line one\nLine two\n\nNew paragraph"))
        ->toContain("Line one<br />\nLine two")
        ->toContain('<p>New paragraph</p>');
});

test('a new entry can be created as a copy of another entry, including its components', function () {
    $source = TextLibraryEntry::factory()->create(['pdf_display_name' => 'Display']);
    TextComponent::factory()->for($source, 'entry')->header()->create(['text' => 'Head', 'position' => 0]);
    TextComponent::factory()->for($source, 'entry')->prayerResponse(Speaker::Priest, Speaker::PeopleAndChoir)
        ->create(['text' => 'Prayer', 'response_text' => 'Amen', 'position' => 1]);
    $target = MusicLibraryChapter::factory()->create();

    Livewire::actingAs(textManager())
        ->test('text-library.chapter', ['chapterId' => $target->id, 'name' => $target->name, 'sortKey' => $target->sort_key])
        ->set('entryName', 'Copy')->set('entrySortKey', 'b')->set('copyFromEntryId', $source->id)
        ->call('addEntry')->assertHasNoErrors()->assertSet('copyFromEntryId', null);

    $copy = $target->textEntries()->firstOrFail();
    expect($copy->name)->toBe('Copy')
        ->and($copy->pdf_display_name)->toBe('Display')
        ->and($copy->components)->toHaveCount(2)
        ->and($copy->components[0]->type)->toBe(TextComponentType::Header)
        ->and($copy->components[0]->text)->toBe('Head')
        ->and($copy->components[1]->speaker)->toBe(Speaker::Priest)
        ->and($copy->components[1]->response_speaker)->toBe(Speaker::PeopleAndChoir)
        ->and($copy->components[1]->response_text)->toBe('Amen')
        ->and($source->components()->count())->toBe(2)
        ->and($copy->components->pluck('id')->intersect($source->components->pluck('id')))->toBeEmpty();
});

test('copying from a nonexistent entry is rejected', function () {
    $chapter = MusicLibraryChapter::factory()->create();

    Livewire::actingAs(textManager())
        ->test('text-library.chapter', ['chapterId' => $chapter->id, 'name' => $chapter->name, 'sortKey' => $chapter->sort_key])
        ->set('entryName', 'Copy')->set('entrySortKey', 'b')->set('copyFromEntryId', 9999)
        ->call('addEntry')->assertHasErrors('copyFromEntryId');

    expect(TextLibraryEntry::count())->toBe(0);
});
