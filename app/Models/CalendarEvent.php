<?php

namespace App\Models;

use App\Enums\CalendarEventType;
use App\Enums\CalendarRecurrence;
use Carbon\CarbonInterface;
use Database\Factories\CalendarEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property string $title
 * @property string|null $description
 * @property CalendarEventType $type
 * @property CarbonInterface $starts_at
 * @property CarbonInterface $ends_at
 * @property bool $all_day
 * @property string|null $location
 * @property CalendarRecurrence $recurrence
 * @property int $recurrence_interval
 * @property CarbonInterface|null $recurrence_until
 * @property int|null $created_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read User|null $creator
 */
class CalendarEvent extends Model
{
    /** @use HasFactory<CalendarEventFactory> */
    use HasFactory;

    public const PARISH_TIMEZONE = 'America/New_York';

    protected $fillable = [
        'title',
        'description',
        'type',
        'starts_at',
        'ends_at',
        'all_day',
        'location',
        'recurrence',
        'recurrence_interval',
        'recurrence_until',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CalendarEventType::class,
            'recurrence' => CalendarRecurrence::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'all_day' => 'boolean',
            'recurrence_interval' => 'integer',
            'recurrence_until' => 'date',
        ];
    }

    protected static function newFactory(): CalendarEventFactory
    {
        return CalendarEventFactory::new();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<CalendarEventException, $this>
     */
    public function exceptions(): HasMany
    {
        return $this->hasMany(CalendarEventException::class);
    }

    public function exceptionFor(CarbonInterface $originalStart): ?CalendarEventException
    {
        return $this->exceptions->first(
            fn (CalendarEventException $exception): bool => $exception->original_starts_at->getTimestamp() === $originalStart->getTimestamp()
        );
    }

    /**
     * An unsaved copy of this event carrying one occurrence's effective values.
     */
    public function forOccurrence(CarbonInterface $originalStart): static
    {
        $copy = clone $this;
        $exception = $this->exceptionFor($originalStart);
        $duration = $this->durationInSeconds();

        $start = $exception?->starts_at ?? $originalStart;
        $end = $exception?->ends_at ?? $start->copy()->addSeconds($duration);

        $copy->forceFill(array_merge(
            ['starts_at' => $start, 'ends_at' => $end],
            $exception ? array_filter([
                'title' => $exception->title,
                'description' => $exception->description,
                'type' => $exception->type,
                'location' => $exception->location,
            ], fn (mixed $value): bool => $value !== null) : [],
        ));

        return $copy;
    }

    public function isRecurring(): bool
    {
        return $this->recurrence !== CalendarRecurrence::None;
    }

    public function durationInSeconds(): int
    {
        return (int) $this->starts_at->diffInSeconds($this->ends_at);
    }

    /**
     * Expand this event (and its recurrence) into occurrence start times within [from, to].
     *
     * @return Collection<int, CarbonInterface>
     */
    public function occurrenceStartsBetween(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $starts = collect();
        $cursor = $this->starts_at->copy();
        $rangeEnd = $to->copy();

        if ($this->recurrence_until !== null) {
            $untilEnd = Carbon::parse(
                $this->recurrence_until->format('Y-m-d'),
                self::PARISH_TIMEZONE,
            )->endOfDay()->utc();

            if ($untilEnd->lt($rangeEnd)) {
                $rangeEnd = $untilEnd;
            }
        }

        if (! $this->isRecurring()) {
            if ($cursor->betweenIncluded($from, $rangeEnd)) {
                $starts->push($cursor);
            }

            return $starts;
        }

        $guard = 0;

        while ($cursor->lt($from) && $guard < 10000) {
            $cursor = $this->nextOccurrenceStart($cursor);
            $guard++;
        }

        $guard = 0;

        while ($cursor->lte($rangeEnd) && $guard < 10000) {
            if ($cursor->gte($from)) {
                $starts->push($cursor->copy());
            }

            $cursor = $this->nextOccurrenceStart($cursor);
            $guard++;
        }

        return $starts;
    }

    public function nextOccurrenceStart(CarbonInterface $fromStart): CarbonInterface
    {
        $interval = max(1, $this->recurrence_interval);

        return match ($this->recurrence) {
            CalendarRecurrence::Weekly => $fromStart->copy()->addWeeks($interval),
            CalendarRecurrence::Monthly => $fromStart->copy()->addMonthsNoOverflow($interval),
            CalendarRecurrence::None => $fromStart->copy()->addYears(100),
        };
    }

    /**
     * ICS RRULE fragment without the "RRULE:" prefix, or null when not recurring.
     */
    public function toRrule(): ?string
    {
        if (! $this->isRecurring()) {
            return null;
        }

        $parts = [
            'FREQ='.strtoupper($this->recurrence->value),
            'INTERVAL='.max(1, $this->recurrence_interval),
        ];

        if ($this->recurrence_until !== null) {
            $parts[] = 'UNTIL='.Carbon::parse(
                $this->recurrence_until->format('Y-m-d'),
                self::PARISH_TIMEZONE,
            )->endOfDay()->utc()->format('Ymd\THis\Z');
        }

        return implode(';', $parts);
    }

    /**
     * Collect occurrence DTOs for every stored event overlapping the range, with
     * per-occurrence exceptions (cancelled or overridden) applied. `event` is a copy
     * carrying the occurrence's effective values; `original_starts_at` identifies it.
     *
     * @return Collection<int, array{event: self, starts_at: CarbonInterface, ends_at: CarbonInterface, original_starts_at: CarbonInterface, is_exception: bool}>
     */
    public static function occurrencesBetween(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return static::query()
            ->with('exceptions')
            ->orderBy('starts_at')
            ->get()
            ->flatMap(function (self $event) use ($from, $to): Collection {
                $candidates = $event->occurrenceStartsBetween($from, $to)->keyBy(fn (CarbonInterface $start): int => $start->getTimestamp());

                foreach ($event->exceptions as $exception) {
                    if ($exception->starts_at !== null) {
                        $candidates->put($exception->original_starts_at->getTimestamp(), $exception->original_starts_at);
                    }
                }

                return $candidates
                    ->map(function (CarbonInterface $original) use ($event, $from, $to): ?array {
                        $exception = $event->exceptionFor($original);

                        if ($exception?->is_cancelled) {
                            return null;
                        }

                        $occurrence = $event->forOccurrence($original);

                        if (! $occurrence->starts_at->betweenIncluded($from, $to)) {
                            return null;
                        }

                        return [
                            'event' => $occurrence,
                            'starts_at' => $occurrence->starts_at,
                            'ends_at' => $occurrence->ends_at,
                            'original_starts_at' => $original,
                            'is_exception' => $exception !== null,
                        ];
                    })
                    ->filter();
            })
            ->sortBy('starts_at')
            ->values();
    }
}
