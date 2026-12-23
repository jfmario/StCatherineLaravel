<?php

use App\Ai\Data\ReadOnlyQueryGuard;
use App\Ai\Data\SiteDataCatalog;
use App\Ai\Data\UnsafeQueryException;
use App\Ai\Tools\QuerySiteData;
use App\Models\ChoirBook;
use App\Models\ChoirBookPiece;
use App\Models\ContactMessage;
use App\Models\MusicLibraryEntry;
use App\Models\Page;
use App\Models\User;
use Laravel\Ai\Tools\Request;

function guardRows(string $sql): array
{
    return app(ReadOnlyQueryGuard::class)->run($sql)['rows'];
}

test('every table in the catalog can be queried with all of its columns', function () {
    foreach (app(SiteDataCatalog::class)->tables() as $table) {
        $columns = implode(', ', array_keys($table->columns));

        expect(guardRows("SELECT {$columns} FROM {$table->name}"))->toBeArray();
    }
});

test('only published pages can be read, even by a query that looks for drafts', function () {
    Page::factory()->create(['name' => 'Visible', 'published_at' => now()->subDay()]);
    Page::factory()->create(['name' => 'Draft', 'published_at' => null]);
    Page::factory()->create(['name' => 'Scheduled', 'published_at' => now()->addDay()]);

    expect(array_column(guardRows('SELECT name FROM pages'), 'name'))->toBe(['Visible'])
        ->and(guardRows('select name from pages where published_at is null'))->toBe([])
        ->and(array_column(guardRows('WITH x AS (SELECT * FROM pages) SELECT name FROM x'), 'name'))->toBe(['Visible']);
});

test('unpublished choir books and their pieces are hidden', function () {
    $published = ChoirBook::factory()->create(['published' => true]);
    $hidden = ChoirBook::factory()->create(['published' => false]);
    ChoirBookPiece::factory()->for($published)->create();
    ChoirBookPiece::factory()->for($hidden)->create();

    expect(array_column(guardRows('SELECT id FROM choir_books'), 'id'))->toBe([$published->id])
        ->and(array_column(guardRows('SELECT choir_book_id FROM choir_book_pieces'), 'choir_book_id'))->toBe([$published->id]);
});

test('columns outside the catalog do not exist', function (string $sql) {
    Page::factory()->create(['published_at' => now()->subDay()]);
    MusicLibraryEntry::factory()->create();

    $result = app(QuerySiteData::class)->handle(new Request(['sql' => $sql]));

    expect($result)->toStartWith('Query failed:');
})->with([
    'page author' => 'SELECT user_id FROM pages',
    'storage path' => 'SELECT sheet_music_pdf_path FROM music_library_entries',
]);

test('unsafe queries are refused', function (string $sql) {
    ContactMessage::factory()->create();
    User::factory()->create();

    expect(fn () => guardRows($sql))->toThrow(UnsafeQueryException::class);
})->with([
    'write' => 'DELETE FROM pages',
    'write inside a CTE' => 'WITH x AS (DELETE FROM pages RETURNING id) SELECT * FROM x',
    'second statement' => 'SELECT 1; DROP TABLE pages',
    'closing the wrapper' => 'SELECT 1) AS a, (SELECT * FROM users',
    'private table' => 'SELECT * FROM users',
    'private table in a subquery' => 'SELECT (SELECT email FROM contact_messages LIMIT 1) AS email',
    'private table in a union' => 'SELECT name FROM pages UNION SELECT email FROM users',
    'conversation history' => 'SELECT content FROM agent_conversation_messages',
    'sqlite schema prefix' => 'SELECT * FROM main.pages',
    'postgres schema prefix' => 'SELECT * FROM public.pages',
    'double quoted name' => 'SELECT * FROM "users"',
    'bracketed name' => 'SELECT * FROM [users]',
    'backticked name' => 'SELECT * FROM `users`',
    'comment' => 'SELECT 1 /* hidden */',
    'line comment' => 'SELECT 1 -- hidden',
    'catalog table' => 'SELECT * FROM sqlite_master',
    'postgres catalog' => 'SELECT * FROM pg_user',
    'pragma function' => "SELECT * FROM pragma_table_info('users')",
    'sql running function' => "SELECT query_to_xml('select * from users', true, true, '')",
    'file function' => "SELECT load_extension('evil')",
    'unknown function' => 'SELECT randomblob(10)',
    'recursion' => 'WITH RECURSIVE n(i) AS (SELECT 1) SELECT * FROM n',
    'escape string' => "SELECT E'x'",
    'dollar quoting' => 'SELECT $$x$$',
    'bound parameter' => 'SELECT * FROM pages WHERE id = ?',
]);

test('text inside string literals is not mistaken for SQL', function () {
    Page::factory()->create(['name' => "users; drop -- it's", 'published_at' => now()->subDay()]);

    expect(guardRows("SELECT name FROM pages WHERE name = 'users; drop -- it''s'"))->toHaveCount(1);
});

test('results are capped and say so', function () {
    config(['assistant.query.max_rows' => 2]);
    Page::factory()->count(3)->create(['published_at' => now()->subDay()]);

    $result = app(ReadOnlyQueryGuard::class)->run('SELECT id FROM pages;');

    expect($result['rows'])->toHaveCount(2)->and($result['truncated'])->toBeTrue();
});

test('the connection is writable again after a query', function () {
    guardRows('SELECT id FROM pages');

    Page::factory()->create();

    expect(Page::count())->toBe(1);
});
