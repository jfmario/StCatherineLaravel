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
    entryEditor($entry, $user)->call('startInlineAdd', 'header', 0)->assertForbidden();
    entryEditor($entry, $user)->call('previewMarkdown', '**x**')->assertForbidden();
    Livewire::actingAs($user)->test('text-library.book', ['bookId' => 1, 'name' => 'x', 'sortKey' => 'x'])->call('deleteBook')->assertForbidden();
});

test('deleting a chapter or book cascades to text entries and components', function () {
    $component = TextComponent::factory()->create();

    $component->entry->chapter->delete();

    expect(TextLibraryEntry::count())->toBe(0)->and(TextComponent::count())->toBe(0);
});

test('a saved component can be edited inline and only its own fields are kept', function () {
    $entry = TextLibraryEntry::factory()->create();
    $component = TextComponent::factory()->for($entry, 'entry')->prayerResponse(Speaker::Priest, Speaker::PeopleAndChoir)
        ->create(['text' => 'Old', 'response_text' => 'Amen', 'position' => 0]);

    entryEditor($entry)
        ->call('toggle')
        ->call('startInlineEdit', $component->id)
        ->assertSet('editingComponentId', $component->id)
        ->assertSet('draft.text', 'Old')
        ->set('draft.text', 'New prayer')
        ->set('draft.response_text', 'So be it')
        ->set('draft.speaker', Speaker::Reader->value)
        ->call('saveInlineEdit')
        ->assertHasNoErrors()
        ->assertSet('draft', null)
        ->assertSet('editingComponentId', null)
        ->assertSee('New prayer');

    $component->refresh();

    expect($component->text)->toBe('New prayer')
        ->and($component->response_text)->toBe('So be it')
        ->and($component->speaker)->toBe(Speaker::Reader)
        ->and($component->position)->toBe(0)
        ->and($entry->components()->count())->toBe(1);
});

test('inline edit validates by type and can be cancelled', function () {
    $entry = TextLibraryEntry::factory()->create();
    $component = TextComponent::factory()->for($entry, 'entry')->prayerResponse(Speaker::Priest, Speaker::PeopleAndChoir)
        ->create(['text' => 'Keep', 'position' => 0]);

    entryEditor($entry)
        ->call('startInlineEdit', $component->id)
        ->set('draft.text', '')
        ->set('draft.speaker', 'bogus')
        ->set('draft.response_speaker', '')
        ->call('saveInlineEdit')
        ->assertHasErrors(['draft.text', 'draft.speaker', 'draft.response_speaker'])
        ->call('cancelInlineDraft')
        ->assertSet('draft', null)
        ->assertSet('editingComponentId', null);

    expect($component->fresh()->text)->toBe('Keep');
});

test('inline edit, delete and move are permission gated and scoped to the entry', function () {
    $entry = TextLibraryEntry::factory()->create();
    $mine = TextComponent::factory()->for($entry, 'entry')->create(['text' => 'mine', 'position' => 0]);
    $other = TextComponent::factory()->create(['text' => 'untouched']);

    $guest = User::factory()->create();
    entryEditor($entry, $guest)->call('startInlineEdit', $mine->id)->assertForbidden();
    entryEditor($entry, $guest)->call('saveInlineEdit')->assertForbidden();
    entryEditor($entry, $guest)->call('deleteComponent', $mine->id)->assertForbidden();
    entryEditor($entry, $guest)->call('moveSavedComponent', $mine->id, 1)->assertForbidden();

    entryEditor($entry)->call('startInlineEdit', $other->id)->assertNotFound();
    entryEditor($entry)->call('deleteComponent', $other->id)->assertNotFound();

    expect($other->fresh()->text)->toBe('untouched')->and($mine->fresh())->not->toBeNull();
});

test('saved components can be moved and deleted with positions kept contiguous', function () {
    $entry = TextLibraryEntry::factory()->create();
    $components = collect(['A', 'B', 'C'])->map(
        fn (string $text, int $position) => TextComponent::factory()->for($entry, 'entry')->create(['text' => $text, 'position' => $position])
    );

    $editor = entryEditor($entry)->call('toggle');

    $editor->call('moveSavedComponent', $components[2]->id, -1);
    expect($entry->components()->orderBy('position')->pluck('text')->all())->toBe(['A', 'C', 'B']);

    $editor->call('moveSavedComponent', $components[0]->id, -1);
    expect($entry->components()->orderBy('position')->pluck('text')->all())->toBe(['A', 'C', 'B']);

    $editor->call('deleteComponent', $components[0]->id);
    expect($entry->components()->orderBy('position')->pluck('text')->all())->toBe(['C', 'B'])
        ->and($entry->components()->orderBy('position')->pluck('position')->all())->toBe([0, 1]);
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

test('speaker and text components can use Person 1 and Person 2', function (Speaker $speaker, string $label) {
    $entry = TextLibraryEntry::factory()->create();

    entryEditor($entry)
        ->call('toggle')
        ->call('startInlineAdd', TextComponentType::SpeakerText->value, 0)
        ->assertSee($label)
        ->set('draft.text', 'A line')
        ->set('draft.speaker', $speaker->value)
        ->call('saveInlineAdd')
        ->assertHasNoErrors()
        ->assertSee($label)
        ->assertSee('A line');

    expect($entry->components()->firstOrFail()->speaker)->toBe($speaker);
})->with([
    'person 1' => [Speaker::Person1, 'Person 1'],
    'person 2' => [Speaker::Person2, 'Person 2'],
]);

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
        ->call('cancelInlineDraft')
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
