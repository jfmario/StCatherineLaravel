<?php

namespace App\Models;

use App\Enums\Speaker;
use App\Enums\TextComponentType;
use Database\Factories\TextComponentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One row per component; unused columns for a given type stay null.
 *
 * @property int $id
 * @property int $text_library_entry_id
 * @property int $position
 * @property TextComponentType $type
 * @property string $text Markdown
 * @property Speaker|null $speaker
 * @property Speaker|null $response_speaker
 * @property string|null $response_text Markdown
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'text_library_entry_id',
    'position',
    'type',
    'text',
    'speaker',
    'response_speaker',
    'response_text',
])]
class TextComponent extends Model
{
    /** @use HasFactory<TextComponentFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TextComponentType::class,
            'speaker' => Speaker::class,
            'response_speaker' => Speaker::class,
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<TextLibraryEntry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(TextLibraryEntry::class, 'text_library_entry_id');
    }
}
