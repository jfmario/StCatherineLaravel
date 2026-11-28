<?php

namespace App\Models;

use Database\Factories\TextLibraryEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $music_library_chapter_id
 * @property string $name
 * @property string|null $pdf_display_name
 * @property string $sort_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['music_library_chapter_id', 'name', 'pdf_display_name', 'sort_key'])]
class TextLibraryEntry extends Model
{
    /** @use HasFactory<TextLibraryEntryFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<MusicLibraryChapter, $this>
     */
    public function chapter(): BelongsTo
    {
        return $this->belongsTo(MusicLibraryChapter::class, 'music_library_chapter_id');
    }

    /**
     * @return HasMany<TextComponent, $this>
     */
    public function components(): HasMany
    {
        return $this->hasMany(TextComponent::class)->orderBy('position');
    }

    /**
     * Get the display name for PDF generation.
     * Returns pdf_display_name when present and not empty, otherwise falls back to name.
     */
    public function getPdfDisplayName(): string
    {
        return filled($this->pdf_display_name) ? $this->pdf_display_name : $this->name;
    }
}
