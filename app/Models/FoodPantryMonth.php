<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\FoodPantryMonthFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property CarbonInterface $month
 * @property string $item
 * @property int|null $created_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read User|null $creator
 */
class FoodPantryMonth extends Model
{
    /** @use HasFactory<FoodPantryMonthFactory> */
    use HasFactory;

    protected $fillable = [
        'month',
        'item',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'month' => 'date:Y-m-d',
        ];
    }

    protected static function newFactory(): FoodPantryMonthFactory
    {
        return FoodPantryMonthFactory::new();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Normalize any date to the first day of its month, as stored in the database.
     */
    public static function monthKey(CarbonInterface $date): string
    {
        return Carbon::instance($date)->startOfMonth()->toDateString();
    }

    /**
     * The items for the given months, keyed by month key (Y-m-d of the first day).
     *
     * @param  list<string>  $monthKeys
     * @return array<string, string>
     */
    public static function itemsForMonths(array $monthKeys): array
    {
        return static::query()
            ->whereIn('month', $monthKeys)
            ->get()
            ->mapWithKeys(fn (self $row): array => [$row->month->toDateString() => $row->item])
            ->all();
    }
}
