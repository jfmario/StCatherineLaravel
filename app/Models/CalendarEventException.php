<?php

namespace App\Models;

use App\Enums\CalendarEventType;
use Carbon\CarbonInterface;
use Database\Factories\CalendarEventExceptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cancels or overrides a single occurrence of a recurring CalendarEvent.
 * Null override columns inherit from the series.
 *
 * @property int $id
 * @property int $calendar_event_id
 * @property CarbonInterface $original_starts_at
 * @property bool $is_cancelled
 * @property string|null $title
 * @property string|null $description
 * @property CalendarEventType|null $type
 * @property string|null $location
 * @property CarbonInterface|null $starts_at
 * @property CarbonInterface|null $ends_at
 */
class CalendarEventException extends Model
{
    /** @use HasFactory<CalendarEventExceptionFactory> */
    use HasFactory;

    protected $fillable = [
        'calendar_event_id',
        'original_starts_at',
        'is_cancelled',
        'title',
        'description',
        'type',
        'location',
        'starts_at',
        'ends_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'original_starts_at' => 'datetime',
            'is_cancelled' => 'boolean',
            'type' => CalendarEventType::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CalendarEvent, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(CalendarEvent::class, 'calendar_event_id');
    }
}
