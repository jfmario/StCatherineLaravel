<?php

namespace App\Models;

use App\Enums\ChoirBookPieceType;
use App\Enums\PagePreference;
use Database\Factories\ChoirBookPieceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $choir_book_id
 * @property int $position
 * @property ChoirBookPieceType $type
 * @property array<string, mixed> $data
 * @property PagePreference|null $page_preference
 * @property bool $exclude_from_toc
 * @property string|null $toc_name
 * @property int $copies
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TextLibraryEntry|null $text_library_entry
 * @property-read MusicLibraryEntry|null $music_library_entry
 */
#[Fillable(['choir_book_id', 'position', 'type', 'data', 'page_preference', 'exclude_from_toc', 'toc_name', 'copies'])]
class ChoirBookPiece extends Model
{
    /** @use HasFactory<ChoirBookPieceFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ChoirBookPieceType::class,
            'page_preference' => PagePreference::class,
            'data' => 'array',
            'position' => 'integer',
            'exclude_from_toc' => 'boolean',
            'copies' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ChoirBook, $this>
     */
    public function choirBook(): BelongsTo
    {
        return $this->belongsTo(ChoirBook::class);
    }

    /**
     * Get the text library entry if this piece references one.
     *
     * @return Attribute<TextLibraryEntry|null, never>
     */
    protected function textLibraryEntry(): Attribute
    {
        return Attribute::get(function (): ?TextLibraryEntry {
            if ($this->type !== ChoirBookPieceType::TextLibrary) {
                return null;
            }

            $entryId = $this->data['text_library_entry_id'] ?? null;

            return $entryId ? TextLibraryEntry::find($entryId) : null;
        });
    }

    /**
     * Get the music library entry if this piece references one.
     *
     * @return Attribute<MusicLibraryEntry|null, never>
     */
    protected function musicLibraryEntry(): Attribute
    {
        return Attribute::get(function (): ?MusicLibraryEntry {
            if ($this->type !== ChoirBookPieceType::MusicLibrary) {
                return null;
            }

            $entryId = $this->data['music_library_entry_id'] ?? null;

            return $entryId ? MusicLibraryEntry::find($entryId) : null;
        });
    }
}
