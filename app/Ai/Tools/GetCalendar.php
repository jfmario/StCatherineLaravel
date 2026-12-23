<?php

namespace App\Ai\Tools;

use App\Models\CalendarEvent;
use App\Support\LiturgicalCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class GetCalendar implements Tool
{
    private const MAX_DAYS = 92;

    public function __construct(private LiturgicalCalendar $liturgicalCalendar) {}

    public function name(): string
    {
        return 'get_calendar';
    }

    public function description(): string
    {
        return 'Get parish services and events between two dates (at most '.self::MAX_DAYS.' days), with repeats and cancellations applied, plus the date of Pascha and the liturgical color for the start date.';
    }

    public function handle(Request $request): string
    {
        try {
            $dates = $request->validate([
                'start_date' => ['required', 'date_format:Y-m-d'],
                'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            ]);
        } catch (ValidationException $exception) {
            return 'Invalid dates: '.$exception->getMessage();
        }

        $timezone = CalendarEvent::PARISH_TIMEZONE;
        $from = CarbonImmutable::parse($dates['start_date'], $timezone)->startOfDay();
        $to = CarbonImmutable::parse($dates['end_date'], $timezone)->endOfDay();

        if ($from->diffInDays($to) > self::MAX_DAYS) {
            return 'Ask for at most '.self::MAX_DAYS.' days at a time.';
        }

        $events = CalendarEvent::occurrencesBetween($from->utc(), $to->utc())
            ->map(fn (array $occurrence): array => array_filter([
                'title' => $occurrence['event']->title,
                'type' => $occurrence['event']->type->label(),
                'starts' => $occurrence['starts_at']->copy()->setTimezone($timezone)->format($occurrence['event']->all_day ? 'D Y-m-d' : 'D Y-m-d g:i A'),
                'ends' => $occurrence['ends_at']->copy()->setTimezone($timezone)->format($occurrence['event']->all_day ? 'D Y-m-d' : 'D Y-m-d g:i A'),
                'location' => $occurrence['event']->location,
                'description' => $occurrence['event']->description,
            ]))
            ->values();

        return (string) json_encode([
            'timezone' => $timezone,
            'liturgical_color_on_start_date' => $this->liturgicalCalendar->colorAt($from->addHours(12))->value,
            'pascha' => $this->liturgicalCalendar->orthodoxPascha($from->year)->toDateString(),
            'events' => $events,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'start_date' => $schema->string()->description('First day, as YYYY-MM-DD.')->required(),
            'end_date' => $schema->string()->description('Last day, as YYYY-MM-DD.')->required(),
        ];
    }
}
