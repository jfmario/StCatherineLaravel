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
        $events = CalendarEvent::query()->orderBy('starts_at')->get();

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
            $lines = array_merge($lines, $this->veventLines($event));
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
     * @return list<string>
     */
    private function veventLines(CalendarEvent $event): array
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

        $rrule = $event->toRrule();

        if ($rrule !== null) {
            $lines[] = 'RRULE:'.$rrule;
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
