<?php

namespace App\Models;

use App\Enums\CongregationBookletEntryType;
use Database\Factories\CongregationBookletEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $congregation_booklet_id
 * @property int $position
 * @property CongregationBookletEntryType $type
 * @property array<string, mixed> $data
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TextLibraryEntry|null $text_library_entry
 */
#[Fillable(['congregation_booklet_id', 'position', 'type', 'data'])]
class CongregationBookletEntry extends Model
{
    /** @use HasFactory<CongregationBookletEntryFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CongregationBookletEntryType::class,
            'data' => 'array',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<CongregationBooklet, $this>
     */
    public function congregationBooklet(): BelongsTo
    {
        return $this->belongsTo(CongregationBooklet::class);
    }

    /**
     * Get the text library entry when this row references one.
     *
     * @return Attribute<TextLibraryEntry|null, never>
     */
    protected function textLibraryEntry(): Attribute
    {
        return Attribute::get(function (): ?TextLibraryEntry {
            if ($this->type !== CongregationBookletEntryType::TextLibrary) {
                return null;
            }

            $entryId = $this->data['text_library_entry_id'] ?? null;

            return $entryId ? TextLibraryEntry::find($entryId) : null;
        });
    }
}
