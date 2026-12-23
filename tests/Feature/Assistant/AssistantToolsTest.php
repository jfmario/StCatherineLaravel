<?php

use App\Ai\Agents\ParishAssistantAgent;
use App\Ai\Tools\GetCalendar;
use App\Ai\Tools\GetMusicPdfLink;
use App\Ai\Tools\ReadSitePage;
use App\Ai\Tools\SearchWeb;
use App\Enums\CalendarRecurrence;
use App\Models\CalendarEvent;
use App\Models\CalendarEventException;
use App\Models\MusicLibraryEntry;
use App\Support\MusicLibraryMedia;
use Aws\BedrockAgentCore\BedrockAgentCoreClient;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Tools\Request;

test('the calendar expands repeating services and leaves out cancelled ones', function () {
    $event = CalendarEvent::factory()->create([
        'title' => 'Bible Study',
        'starts_at' => '2026-12-07 23:30:00',
        'ends_at' => '2026-12-08 00:30:00',
        'all_day' => false,
        'recurrence' => CalendarRecurrence::Weekly,
        'recurrence_interval' => 1,
        'recurrence_until' => null,
    ]);
    CalendarEventException::factory()->for($event, 'event')->create([
        'original_starts_at' => '2026-12-14 23:30:00',
        'is_cancelled' => true,
    ]);

    $result = json_decode(app(GetCalendar::class)->handle(new Request(['start_date' => '2026-12-07', 'end_date' => '2026-12-21'])), true);

    expect(array_column($result['events'], 'starts'))->toBe(['Mon 2026-12-07 6:30 PM', 'Mon 2026-12-21 6:30 PM']);
});

test('the calendar refuses ranges that are too long or backwards', function (string $start, string $end) {
    $result = app(GetCalendar::class)->handle(new Request(['start_date' => $start, 'end_date' => $end]));

    expect(json_decode($result))->toBeNull();
})->with([
    'too long' => ['2026-01-01', '2026-12-31'],
    'backwards' => ['2026-02-01', '2026-01-01'],
]);

test('public pages can be read as text', function (string $page, string $expected) {
    expect(app(ReadSitePage::class)->handle(new Request(['page' => $page])))
        ->toContain($expected)
        ->not->toContain('<');
})->with([
    'home' => ['home', 'Divine Liturgy: Sun 4:00 PM'],
    'contact' => ['contact', 'Contact us'],
    'food pantry' => ['acts', 'ACTS Food Pantry Donations'],
]);

test('the music PDF link is a signed link that says when it expires', function () {
    Storage::fake(MusicLibraryMedia::DISK)->buildTemporaryUrlsUsing(fn (string $path): string => 'https://signed.test/'.$path);
    $entry = MusicLibraryEntry::factory()->withPdf()->create();

    $result = json_decode(app(GetMusicPdfLink::class)->handle(new Request(['entry_id' => $entry->id])), true);

    expect($result)->toBe([
        'name' => $entry->name,
        'pdf_url' => 'https://signed.test/'.$entry->sheet_music_pdf_path,
        'expires_in_minutes' => MusicLibraryMedia::URL_LIFETIME_MINUTES,
    ]);
});

test('no music PDF link is given for a piece without one', function () {
    $entry = MusicLibraryEntry::factory()->create();

    expect(app(GetMusicPdfLink::class)->handle(new Request(['entry_id' => $entry->id])))->toContain('no sheet music PDF')
        ->and(app(GetMusicPdfLink::class)->handle(new Request(['entry_id' => $entry->id + 1])))->toContain('No music library piece');
});

test('web search sends a shortened query and returns the results', function () {
    $client = Mockery::mock(BedrockAgentCoreClient::class);
    $client->shouldReceive('invokeWebSearch')->once()->withArgs(
        fn (array $arguments): bool => $arguments['webSearchId'] === 'web-search.v1' && strlen($arguments['searchQuery']) === 200
    )->andReturn(['results' => [['title' => 'Theosis', 'url' => 'https://example.test/theosis', 'text' => 'Union with God.']]]);

    $result = (new SearchWeb($client))->handle(new Request(['query' => str_repeat('a', 300)]));

    expect($result)->toContain('https://example.test/theosis', 'Union with God.');
});

test('the instructions come from the files in resources/agent', function () {
    expect((new ParishAssistantAgent)->instructions())
        ->toContain('encourage them to speak with their priest', 'Orthodox Christian theology', 'Today is');
});
