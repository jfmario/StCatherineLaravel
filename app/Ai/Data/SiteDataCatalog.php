<?php

namespace App\Ai\Data;

use App\Enums\CalendarEventType;
use App\Enums\CalendarRecurrence;
use App\Enums\ChoirBookPieceType;
use App\Enums\CongregationBookletEntryType;
use App\Enums\MusicTradition;
use App\Enums\Speaker;
use App\Enums\TextComponentType;
use BackedEnum;

/**
 * Everything the assistant may query. To expose more data, add a table or column here;
 * anything not listed cannot be read.
 */
class SiteDataCatalog
{
    /**
     * @return list<SiteTable>
     */
    public function tables(): array
    {
        $now = "'".now()->format('Y-m-d H:i:s')."'";
        $published = "published_at IS NOT NULL AND published_at <= {$now}";

        return [
            new SiteTable('pages', 'Published website pages, such as About and Online Resources.', [
                'id' => '',
                'name' => 'Page name',
                'content' => 'HTML',
                'published_at' => '',
                'updated_at' => '',
            ], where: $published),

            new SiteTable('posts', 'Published news posts.', [
                'id' => '',
                'title' => '',
                'slug' => '',
                'excerpt' => 'Optional summary',
                'content' => 'HTML',
                'published_at' => '',
            ], where: $published),

            new SiteTable('calendar_events', 'Calendar event definitions. Use the get_calendar tool for actual dates, since this table does not expand repeats or cancellations.', [
                'id' => '',
                'title' => '',
                'description' => '',
                'type' => $this->values(CalendarEventType::class),
                'starts_at' => 'UTC; first occurrence',
                'ends_at' => 'UTC',
                'all_day' => 'Boolean',
                'location' => '',
                'recurrence' => $this->values(CalendarRecurrence::class),
                'recurrence_interval' => 'Every N weeks or months',
                'recurrence_until' => 'Date, or null',
            ]),

            new SiteTable('music_library_books', 'Music library: top level books.', [
                'id' => '',
                'name' => '',
                'sort_key' => 'Order by this',
                'description' => '',
            ]),

            new SiteTable('music_library_chapters', 'Chapters within a music library book.', [
                'id' => '',
                'music_library_book_id' => 'music_library_books.id',
                'name' => '',
                'sort_key' => 'Order by this',
                'description' => '',
            ]),

            new SiteTable('music_library_entries', 'Pieces of music within a chapter.', [
                'id' => '',
                'music_library_chapter_id' => 'music_library_chapters.id',
                'name' => '',
                'sort_key' => 'Order by this',
                'description' => '',
                'tradition' => $this->values(MusicTradition::class),
                'tone' => 'Octoechos tone 1-8, or null',
                'parts' => 'Number of vocal parts, 1-4',
                'example_youtube_url' => '',
                'has_sheet_music' => 'Boolean',
                'has_note_playback' => 'Boolean',
                'has_example_recording' => 'Boolean',
            ], expressions: [
                'has_sheet_music' => $this->isFilled('sheet_music_pdf_path'),
                'has_note_playback' => $this->isFilled('note_playback_path'),
                'has_example_recording' => $this->isFilled('example_mp3_path'),
            ]),

            new SiteTable('text_library_entries', 'Text library: liturgical texts, filed under music library chapters.', [
                'id' => '',
                'music_library_chapter_id' => 'music_library_chapters.id',
                'name' => '',
                'pdf_display_name' => 'Optional title used in printed books',
                'sort_key' => 'Order by this',
            ]),

            new SiteTable('text_components', 'The ordered parts that make up a text library entry.', [
                'id' => '',
                'text_library_entry_id' => 'text_library_entries.id',
                'position' => 'Order by this',
                'type' => $this->values(TextComponentType::class),
                'text' => 'Markdown',
                'speaker' => $this->values(Speaker::class),
                'response_speaker' => $this->values(Speaker::class),
                'response_text' => 'Markdown',
            ]),

            new SiteTable('choir_books', 'Published choir books.', [
                'id' => '',
                'name' => '',
                'subtitle' => '',
                'sort_key' => 'Order by this',
                'semantic_version' => '',
                'date' => '',
                'instructions' => 'Markdown',
            ], where: 'published = true'),

            new SiteTable('choir_book_pieces', 'Ordered contents of the published choir books.', [
                'id' => '',
                'choir_book_id' => 'choir_books.id',
                'position' => 'Order by this',
                'type' => $this->values(ChoirBookPieceType::class),
                'data' => "JSON. For text_library pieces data->>'text_library_entry_id'; for music_library pieces data->>'music_library_entry_id'; headers hold their own text.",
                'toc_name' => 'Optional name in the table of contents',
                'copies' => 'How many times this piece is printed in the compiled PDF',
            ], where: 'choir_book_id IN (SELECT id FROM choir_books)'),

            new SiteTable('congregation_booklets', 'Booklets the congregation follows during services.', [
                'id' => '',
                'name' => '',
                'subtitle' => '',
                'sort_key' => 'Order by this',
                'semantic_version' => '',
                'date' => '',
                'description' => '',
            ]),

            new SiteTable('congregation_booklet_entries', 'Ordered contents of the congregation booklets.', [
                'id' => '',
                'congregation_booklet_id' => 'congregation_booklets.id',
                'position' => 'Order by this',
                'type' => $this->values(CongregationBookletEntryType::class),
                'data' => "JSON. For text_library rows data->>'text_library_entry_id'; other types hold their own text.",
            ]),

            new SiteTable('food_pantry_months', 'The item collected for the ACTS food pantry each month.', [
                'month' => 'First day of the month',
                'item' => 'Item to donate',
            ]),
        ];
    }

    /**
     * @param  class-string<BackedEnum>  $enum
     */
    private function values(string $enum): string
    {
        return 'One of: '.implode(', ', array_column($enum::cases(), 'value'));
    }

    private function isFilled(string $column): string
    {
        return "({$column} IS NOT NULL AND {$column} <> '')";
    }
}
