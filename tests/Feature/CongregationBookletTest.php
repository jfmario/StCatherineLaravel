<?php

use App\Enums\CongregationBookletEntryType;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\Speaker;
use App\Models\CongregationBooklet;
use App\Models\CongregationBookletEntry;
use App\Models\TextLibraryEntry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function congregationBookletManager(): User
{
    return User::factory()->create()->givePermissionTo(PermissionName::ManageCongregationBooklet->value);
}

/**
 * @return array<string, mixed>
 */
function bookletComponentProps(CongregationBooklet $booklet): array
{
    return [
        'congregationBookletId' => $booklet->id,
        'name' => $booklet->name,
        'sortKey' => $booklet->sort_key,
        'semanticVersion' => $booklet->semantic_version,
        'date' => $booklet->date->format('Y-m-d'),
    ];
}

test('only users with the permission or admins can open congregation booklets', function () {
    $this->get(route('admin.congregation-booklets'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())->get(route('admin.congregation-booklets'))->assertForbidden();
    $this->actingAs(congregationBookletManager())->get(route('admin.congregation-booklets'))->assertOk()->assertSee('Congregation Booklets');
    $this->actingAs(User::factory()->create()->assignRole(RoleName::Admin))
        ->get(route('admin.congregation-booklets'))->assertOk();
});

test('the sidebar link only shows for users who can manage congregation booklets', function () {
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertDontSee(route('admin.congregation-booklets'));
    $this->actingAs(congregationBookletManager())->get(route('dashboard'))->assertSee(route('admin.congregation-booklets'));
});

test('booklets are listed in sort order', function () {
    CongregationBooklet::factory()->create(['name' => 'Later', 'sort_key' => 'b']);
    CongregationBooklet::factory()->create(['name' => 'Earlier', 'sort_key' => 'a']);

    Livewire::actingAs(congregationBookletManager())->test('pages::congregation-booklets')
        ->assertSeeInOrder(['Earlier', 'Later']);
});

test('managers can add congregation booklets', function () {
    Livewire::actingAs(congregationBookletManager())->test('pages::congregation-booklets')
        ->set('name', 'Pascha Booklet')
        ->set('sortKey', 'a-pascha')
        ->call('addCongregationBooklet')
        ->assertHasNoErrors();

    $booklet = CongregationBooklet::firstWhere('name', 'Pascha Booklet');

    expect($booklet)->not->toBeNull()
        ->and($booklet->sort_key)->toBe('a-pascha')
        ->and($booklet->semantic_version)->toBe('1.0.0')
        ->and($booklet->date->toDateString())->toBe(now()->toDateString());
});

test('managers can edit version, revision date, subtitle, and description', function () {
    $booklet = CongregationBooklet::factory()->create();

    Livewire::actingAs(congregationBookletManager())->test('congregation-booklet.booklet', bookletComponentProps($booklet))
        ->call('edit')
        ->set('editName', 'New Name')
        ->set('editSubtitle', 'Holy Week')
        ->set('editSemanticVersion', '2.1.0')
        ->set('editDate', '2026-12-01')
        ->set('editDescription', "For the feast.\n\nBring a candle.")
        ->call('updateCongregationBooklet')
        ->assertHasNoErrors()
        ->assertSet('name', 'New Name')
        ->assertSet('subtitle', 'Holy Week')
        ->assertSet('semanticVersion', '2.1.0')
        ->assertSet('date', '2026-12-01')
        ->assertSet('description', "For the feast.\n\nBring a candle.");

    expect($booklet->fresh()->semantic_version)->toBe('2.1.0')
        ->and($booklet->fresh()->date->toDateString())->toBe('2026-12-01')
        ->and($booklet->fresh()->description)->toBe("For the feast.\n\nBring a candle.");

    Livewire::actingAs(congregationBookletManager())->test('congregation-booklet.booklet', bookletComponentProps($booklet->fresh()))
        ->call('edit')
        ->set('editSubtitle', '')
        ->set('editDescription', '')
        ->call('updateCongregationBooklet');

    expect($booklet->fresh()->subtitle)->toBeNull()
        ->and($booklet->fresh()->description)->toBeNull();
});

test('managers can delete congregation booklets and their entries', function () {
    $booklet = CongregationBooklet::factory()->create();
    CongregationBookletEntry::factory()->for($booklet)->count(2)->create();

    Livewire::actingAs(congregationBookletManager())->test('congregation-booklet.booklet', bookletComponentProps($booklet))
        ->call('deleteCongregationBooklet')
        ->assertDispatched('congregation-booklet-deleted');

    expect(CongregationBooklet::count())->toBe(0)
        ->and(CongregationBookletEntry::count())->toBe(0);
});

test('managers can add each entry type', function () {
    $booklet = CongregationBooklet::factory()->create();
    $libraryEntry = TextLibraryEntry::factory()->create();
    $component = Livewire::actingAs(congregationBookletManager())->test('congregation-booklet.booklet', bookletComponentProps($booklet));

    $component
        ->set('entryType', CongregationBookletEntryType::PlainText->value)
        ->set('entryTitle', 'Welcome')
        ->set('entryText', 'Hello.')
        ->call('addEntry')
        ->assertHasNoErrors();

    $component
        ->set('entryType', CongregationBookletEntryType::SpeakerText->value)
        ->set('entryTitle', '')
        ->set('entrySpeaker', Speaker::Reader->value)
        ->set('entryText', 'A reading.')
        ->call('addEntry')
        ->assertHasNoErrors();

    $component
        ->set('entryType', CongregationBookletEntryType::PrayerResponse->value)
        ->set('entryTitle', 'Peace')
        ->set('entrySpeaker', Speaker::Priest->value)
        ->set('entryText', 'Peace be with all.')
        ->set('entryResponseSpeaker', Speaker::PeopleAndChoir->value)
        ->set('entryResponseText', 'And with your spirit.')
        ->call('addEntry')
        ->assertHasNoErrors();

    $component
        ->set('entryType', CongregationBookletEntryType::TextLibrary->value)
        ->set('textLibraryEntryId', (string) $libraryEntry->id)
        ->set('showTitle', true)
        ->call('addEntry')
        ->assertHasNoErrors();

    $entries = CongregationBookletEntry::query()->orderBy('position')->get();

    expect($entries)->toHaveCount(4)
        ->and($entries[0]->type)->toBe(CongregationBookletEntryType::PlainText)
        ->and($entries[0]->data['title'])->toBe('Welcome')
        ->and($entries[0]->data['text'])->toBe('Hello.')
        ->and($entries[1]->type)->toBe(CongregationBookletEntryType::SpeakerText)
        ->and($entries[1]->data['title'])->toBeNull()
        ->and($entries[1]->data['speaker'])->toBe(Speaker::Reader->value)
        ->and($entries[2]->type)->toBe(CongregationBookletEntryType::PrayerResponse)
        ->and($entries[2]->data['response_speaker'])->toBe(Speaker::PeopleAndChoir->value)
        ->and($entries[2]->data['response_text'])->toBe('And with your spirit.')
        ->and($entries[3]->type)->toBe(CongregationBookletEntryType::TextLibrary)
        ->and($entries[3]->data['text_library_entry_id'])->toBe($libraryEntry->id)
        ->and($entries[3]->data['show_title'])->toBeTrue()
        ->and($entries->pluck('position')->all())->toBe([1, 2, 3, 4]);
});

test('music library is not an entry type', function () {
    $booklet = CongregationBooklet::factory()->create();

    Livewire::actingAs(congregationBookletManager())->test('congregation-booklet.booklet', bookletComponentProps($booklet))
        ->set('entryType', 'music_library')
        ->call('addEntry')
        ->assertHasErrors(['entryType']);

    expect(CongregationBookletEntry::count())->toBe(0);
});

test('speaker entries require a known speaker and text', function () {
    $booklet = CongregationBooklet::factory()->create();

    Livewire::actingAs(congregationBookletManager())->test('congregation-booklet.booklet', bookletComponentProps($booklet))
        ->set('entryType', CongregationBookletEntryType::SpeakerText->value)
        ->set('entrySpeaker', 'bogus')
        ->set('entryText', '')
        ->call('addEntry')
        ->assertHasErrors(['entrySpeaker', 'entryText']);
});

test('managers can edit each entry type and hide a library title', function () {
    $booklet = CongregationBooklet::factory()->create();
    $plain = CongregationBookletEntry::factory()->plainText()->for($booklet)->create(['position' => 1]);
    $speaker = CongregationBookletEntry::factory()->speakerText()->for($booklet)->create(['position' => 2]);
    $prayer = CongregationBookletEntry::factory()->prayerResponse()->for($booklet)->create(['position' => 3]);
    $library = CongregationBookletEntry::factory()->textLibrary()->for($booklet)->create(['position' => 4]);
    $replacement = TextLibraryEntry::factory()->create();

    $component = Livewire::actingAs(congregationBookletManager())->test('congregation-booklet.booklet', bookletComponentProps($booklet));

    $component->call('editEntry', $plain->id)
        ->set('editEntryTitle', '')
        ->set('editEntryText', 'Updated body.')
        ->call('updateEntry', $plain->id)
        ->assertHasNoErrors();

    $component->call('editEntry', $speaker->id)
        ->set('editEntrySpeaker', Speaker::Choir->value)
        ->set('editEntryText', 'Updated speech.')
        ->call('updateEntry', $speaker->id)
        ->assertHasNoErrors();

    $component->call('editEntry', $prayer->id)
        ->set('editEntryResponseSpeaker', Speaker::Choir->value)
        ->set('editEntryResponseText', 'Amen.')
        ->call('updateEntry', $prayer->id)
        ->assertHasNoErrors();

    $component->call('editEntry', $library->id)
        ->set('editShowTitle', false)
        ->set('editTextLibraryEntryId', (string) $replacement->id)
        ->call('updateEntry', $library->id)
        ->assertHasNoErrors();

    expect($plain->fresh()->data['title'])->toBeNull()
        ->and($plain->fresh()->data['text'])->toBe('Updated body.')
        ->and($speaker->fresh()->data['speaker'])->toBe(Speaker::Choir->value)
        ->and($speaker->fresh()->data['text'])->toBe('Updated speech.')
        ->and($prayer->fresh()->data['response_speaker'])->toBe(Speaker::Choir->value)
        ->and($prayer->fresh()->data['response_text'])->toBe('Amen.')
        ->and($library->fresh()->data['show_title'])->toBeFalse()
        ->and($library->fresh()->data['text_library_entry_id'])->toBe($replacement->id);
});

test('a text library entry can be added with its title hidden', function () {
    $booklet = CongregationBooklet::factory()->create();
    $libraryEntry = TextLibraryEntry::factory()->create();

    Livewire::actingAs(congregationBookletManager())->test('congregation-booklet.booklet', bookletComponentProps($booklet))
        ->set('entryType', CongregationBookletEntryType::TextLibrary->value)
        ->set('textLibraryEntryId', (string) $libraryEntry->id)
        ->set('showTitle', false)
        ->call('addEntry')
        ->assertHasNoErrors();

    expect(CongregationBookletEntry::first()->data['show_title'])->toBeFalse();
});

test('managers can reorder and delete entries', function () {
    $booklet = CongregationBooklet::factory()->create();
    $first = CongregationBookletEntry::factory()->for($booklet)->create(['position' => 1]);
    $second = CongregationBookletEntry::factory()->for($booklet)->create(['position' => 2]);
    $third = CongregationBookletEntry::factory()->for($booklet)->create(['position' => 3]);

    $component = Livewire::actingAs(congregationBookletManager())->test('congregation-booklet.booklet', bookletComponentProps($booklet));

    $component->call('moveEntryDown', $first->id);
    expect($first->fresh()->position)->toBe(2)
        ->and($second->fresh()->position)->toBe(1);

    $component->call('moveEntryUp', $third->id);
    expect($third->fresh()->position)->toBe(2)
        ->and($first->fresh()->position)->toBe(3);

    $component->call('deleteEntry', $second->id)->assertDispatched('entry-deleted');

    expect(CongregationBookletEntry::find($second->id))->toBeNull();
});

test('managers can insert an entry before or after another entry', function () {
    $booklet = CongregationBooklet::factory()->create();
    $anchor = CongregationBookletEntry::factory()->for($booklet)->create(['position' => 1]);
    $otherBooklet = CongregationBooklet::factory()->create();
    $other = CongregationBookletEntry::factory()->for($otherBooklet)->create(['position' => 1]);

    Livewire::actingAs(congregationBookletManager())->test('congregation-booklet.booklet', bookletComponentProps($booklet))
        ->call('startAddEntry', $anchor->id, 'before')
        ->set('entryType', CongregationBookletEntryType::PlainText->value)
        ->set('entryTitle', 'First')
        ->set('entryText', 'Before.')
        ->call('addEntry')
        ->assertHasNoErrors();

    expect(CongregationBookletEntry::query()->where('congregation_booklet_id', $booklet->id)->orderBy('position')->pluck('position')->all())->toBe([1, 2])
        ->and($anchor->fresh()->position)->toBe(2)
        ->and($other->fresh()->position)->toBe(1);
});

test('an anchor entry from another booklet is rejected', function () {
    $booklet = CongregationBooklet::factory()->create();
    $foreign = CongregationBookletEntry::factory()->create();

    Livewire::actingAs(congregationBookletManager())->test('congregation-booklet.booklet', bookletComponentProps($booklet))
        ->call('startAddEntry', $foreign->id, 'after')
        ->assertNotFound();
});

test('mutations are forbidden without the permission', function () {
    $user = User::factory()->create();
    $booklet = CongregationBooklet::factory()->create();
    $entry = CongregationBookletEntry::factory()->for($booklet)->create();

    $calls = [
        ['deleteCongregationBooklet'],
        ['updateCongregationBooklet'],
        ['addEntry'],
        ['startAddEntry', $entry->id, 'before'],
        ['deleteEntry', $entry->id],
        ['updateEntry', $entry->id],
        ['moveEntryUp', $entry->id],
        ['moveEntryDown', $entry->id],
        ['generatePdf'],
        ['downloadPdf'],
    ];

    foreach ($calls as $call) {
        Livewire::actingAs($user)->test('congregation-booklet.booklet', bookletComponentProps($booklet))
            ->call(...$call)
            ->assertForbidden();
    }
});
