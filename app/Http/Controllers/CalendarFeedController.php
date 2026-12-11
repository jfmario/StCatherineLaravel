<?php

namespace App\Http\Controllers;

use App\Models\CalendarEvent;
use Carbon\CarbonInterface;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class CalendarFeedController extends Controller
{
    public function __invoke(): Response
    {
        $events = CalendarEvent::query()->with('exceptions')->orderBy('starts_at')->get();

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//St Catherine Orthodox Church//Parish Calendar//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:St Catherine Orthodox Church',
            'X-WR-TIMEZONE:'.CalendarEvent::PARISH_TIMEZONE,
        ];

        foreach ($events as $event) {
            $cancelled = $event->exceptions->filter(fn ($exception): bool => $exception->is_cancelled);
            $lines = array_merge($lines, $this->veventLines($event, exdates: $cancelled->pluck('original_starts_at')->all()));

            foreach ($event->exceptions->reject(fn ($exception): bool => $exception->is_cancelled) as $exception) {
                $lines = array_merge($lines, $this->veventLines(
                    $event->forOccurrence($exception->original_starts_at),
                    recurrenceId: $exception->original_starts_at,
                ));
            }
        }

        $lines[] = 'END:VCALENDAR';

        $body = implode("\r\n", $lines)."\r\n";

        return response($body, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="calendar.ics"',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /**
     * @param  list<CarbonInterface>  $exdates
     * @return list<string>
     */
    private function veventLines(CalendarEvent $event, ?CarbonInterface $recurrenceId = null, array $exdates = []): array
    {
        $uid = 'calendar-event-'.$event->id.'@stcatherine';
        $stamp = ($event->updated_at ?? $event->created_at ?? now())->utc()->format('Ymd\THis\Z');
        $summary = $this->escape($event->title);
        $description = $this->escape((string) $event->description);
        $location = $this->escape((string) $event->location);
        $categories = $this->escape($event->type->label());

        $lines = [
            'BEGIN:VEVENT',
            'UID:'.$uid,
            'DTSTAMP:'.$stamp,
            'SUMMARY:'.$summary,
            'CATEGORIES:'.$categories,
        ];

        if ($description !== '') {
            $lines[] = 'DESCRIPTION:'.$description;
        }

        if ($location !== '') {
            $lines[] = 'LOCATION:'.$location;
        }

        if ($event->all_day) {
            $startLocal = $event->starts_at->copy()->timezone(CalendarEvent::PARISH_TIMEZONE);
            $endLocal = $event->ends_at->copy()->timezone(CalendarEvent::PARISH_TIMEZONE);
            $lines[] = 'DTSTART;VALUE=DATE:'.$startLocal->format('Ymd');
            $lines[] = 'DTEND;VALUE=DATE:'.$endLocal->format('Ymd');
        } else {
            $lines[] = 'DTSTART;TZID='.CalendarEvent::PARISH_TIMEZONE.':'.$this->localStamp($event->starts_at);
            $lines[] = 'DTEND;TZID='.CalendarEvent::PARISH_TIMEZONE.':'.$this->localStamp($event->ends_at);
        }

        $rrule = $recurrenceId === null ? $event->toRrule() : null;

        if ($rrule !== null) {
            $lines[] = 'RRULE:'.$rrule;
        }

        $dateKey = $event->all_day ? ';VALUE=DATE' : ';TZID='.CalendarEvent::PARISH_TIMEZONE;
        $dateFormat = fn (CarbonInterface $moment): string => $event->all_day
            ? $moment->copy()->timezone(CalendarEvent::PARISH_TIMEZONE)->format('Ymd')
            : $this->localStamp($moment);

        foreach ($exdates as $exdate) {
            $lines[] = 'EXDATE'.$dateKey.':'.$dateFormat($exdate);
        }

        if ($recurrenceId !== null) {
            $lines[] = 'RECURRENCE-ID'.$dateKey.':'.$dateFormat($recurrenceId);
        }

        $lines[] = 'END:VEVENT';

        return $lines;
    }

    private function localStamp(CarbonInterface $moment): string
    {
        return $moment->copy()->timezone(CalendarEvent::PARISH_TIMEZONE)->format('Ymd\THis');
    }

    private function escape(string $value): string
    {
        $value = str_replace('\\', '\\\\', $value);
        $value = str_replace("\n", '\n', $value);
        $value = str_replace(',', '\,', $value);
        $value = str_replace(';', '\;', $value);

        return Str::of($value)->replace(["\r"], '')->__toString();
    }
}
