<?php

namespace App\Models;

use Database\Factories\CongregationBookletFactory;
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
 * @property string|null $description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'subtitle', 'sort_key', 'semantic_version', 'date', 'description'])]
class CongregationBooklet extends Model
{
    /** @use HasFactory<CongregationBookletFactory> */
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
        ];
    }

    /**
     * @return HasMany<CongregationBookletEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(CongregationBookletEntry::class)->orderBy('position');
    }
}
