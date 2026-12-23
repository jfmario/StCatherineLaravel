<?php

namespace App\Ai\Tools;

use App\Models\MusicLibraryEntry;
use App\Support\MusicLibraryMedia;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class GetMusicPdfLink implements Tool
{
    public function name(): string
    {
        return 'get_music_pdf_link';
    }

    public function description(): string
    {
        return 'Get a temporary link to the sheet music PDF of one music library piece. Find the piece\'s id in music_library_entries with query_site_data first. The link expires after '.MusicLibraryMedia::URL_LIFETIME_MINUTES.' minutes: always tell the user this, give the link exactly as returned, and call this tool again for a fresh link instead of repeating an earlier one.';
    }

    public function handle(Request $request): string
    {
        $entry = MusicLibraryEntry::find($request->integer('entry_id'));

        if ($entry === null) {
            return 'No music library piece has that id.';
        }

        if (blank($entry->sheet_music_pdf_path)) {
            return "\"{$entry->name}\" has no sheet music PDF.";
        }

        return (string) json_encode([
            'name' => $entry->name,
            'pdf_url' => MusicLibraryMedia::url($entry->sheet_music_pdf_path),
            'expires_in_minutes' => MusicLibraryMedia::URL_LIFETIME_MINUTES,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'entry_id' => $schema->integer()->description('music_library_entries.id')->required(),
        ];
    }
}
