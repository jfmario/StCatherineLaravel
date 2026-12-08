<?php

namespace App\Models;

use Database\Factories\ChoirBookFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string|null $subtitle
 * @property string $sort_key
 * @property string $semantic_version
 * @property Carbon $date
 * @property int $target_copies
 * @property string|null $instructions
 * @property bool $published
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'sort_key', 'semantic_version', 'date', 'target_copies', 'subtitle', 'instructions', 'published'])]
class ChoirBook extends Model
{
    /** @use HasFactory<ChoirBookFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'target_copies' => 'integer',
            'published' => 'boolean',
        ];
    }

    /**
     * @return HasMany<ChoirBookPiece, $this>
     */
    public function pieces(): HasMany
    {
        return $this->hasMany(ChoirBookPiece::class)->orderBy('position');
    }
}
