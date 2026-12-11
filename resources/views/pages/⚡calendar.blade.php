<?php

use App\Enums\CalendarEventType;
use App\Enums\CalendarRecurrence;
use App\Enums\PermissionName;
use App\Models\CalendarEvent;
use App\Models\CalendarEventException;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.site')] #[Title('Calendar')] class extends Component {
    public string $viewMode = 'month';

    public string $cursorMonth = '';

    public ?int $editingEventId = null;

    public ?int $viewingEventId = null;

    public string $viewingOccurrenceStart = '';

    public string $title = '';

    public string $type = 'other';

    public bool $allDay = false;

    public string $startsAt = '';

    public string $endsAt = '';

    public string $location = '';

    public string $description = '';

    public string $recurrence = 'none';

    public int $recurrenceInterval = 1;

    public string $recurrenceUntil = '';

    public string $editingScope = 'series';

    public string $editingOccurrenceStart = '';

    public string $rememberedStartTime = '10:00';

    public string $rememberedEndTime = '11:00';

    public function mount(): void
    {
        $this->cursorMonth = now()->timezone(CalendarEvent::PARISH_TIMEZONE)->format('Y-m');
        $this->resetFormDefaults();
    }

    public function canManage(): bool
    {
        return auth()->user()?->can(PermissionName::ManageCalendar->value) ?? false;
    }

    public function previousPeriod(): void
    {
        $this->cursorMonth = $this->cursor()->subMonth()->format('Y-m');
    }

    public function nextPeriod(): void
    {
        $this->cursorMonth = $this->cursor()->addMonth()->format('Y-m');
    }

    public function goToToday(): void
    {
        $this->cursorMonth = now()->timezone(CalendarEvent::PARISH_TIMEZONE)->format('Y-m');
    }

    public function updatedAllDay(bool $value): void
    {
        if ($value) {
            $this->rememberedStartTime = $this->timePart($this->startsAt) ?? $this->rememberedStartTime;
            $this->rememberedEndTime = $this->timePart($this->endsAt) ?? $this->rememberedEndTime;
            $this->startsAt = substr($this->startsAt, 0, 10);
            $this->endsAt = substr($this->endsAt, 0, 10);

            return;
        }

        $this->startsAt = substr($this->startsAt, 0, 10).'T'.$this->rememberedStartTime;
        $this->endsAt = substr($this->endsAt, 0, 10).'T'.$this->rememberedEndTime;
    }

    private function timePart(string $value): ?string
    {
        return strlen($value) > 10 ? substr($value, 11, 5) : null;
    }

    public function openCreate(?string $date = null): void
    {
        abort_unless($this->canManage(), 403);

        $this->resetFormDefaults($date);
        $this->editingEventId = null;
        $this->editingScope = 'series';
        $this->editingOccurrenceStart = '';
        Flux::modal('event-form')->show();
    }

    public function openEdit(int $eventId, string $scope = 'series', string $occurrenceStart = ''): void
    {
        abort_unless($this->canManage(), 403);

        $event = CalendarEvent::query()->with('exceptions')->findOrFail($eventId);
        $isOccurrence = $scope === 'occurrence' && $event->isRecurring() && $occurrenceStart !== '';

        if ($isOccurrence) {
            $event = $event->forOccurrence(Carbon::parse($occurrenceStart)->utc());
        }

        $this->fillFromEvent($event);
        $this->editingScope = $isOccurrence ? 'occurrence' : 'series';
        $this->editingOccurrenceStart = $isOccurrence ? $occurrenceStart : '';
        $this->editingEventId = $event->id;
        $this->viewingEventId = null;
        Flux::modal('event-detail')->close();
        Flux::modal('event-form')->show();
    }

    public function openDetail(int $eventId, string $occurrenceStart): void
    {
        $this->viewingEventId = $eventId;
        $this->viewingOccurrenceStart = $occurrenceStart;
        Flux::modal('event-detail')->show();
    }

    public function saveEvent(): void
    {
        abort_unless($this->canManage(), 403);

        $validated = $this->validate($this->rules());

        $startsAt = $this->parseFormDateTime($validated['startsAt'], (bool) $validated['allDay'], start: true);
        $endsAt = $this->parseFormDateTime($validated['endsAt'], (bool) $validated['allDay'], start: false);

        if ($endsAt->lte($startsAt)) {
            $this->addError('endsAt', 'The end must be after the start.');

            return;
        }

        $payload = [
            'title' => $validated['title'],
            'description' => $validated['description'] ?: null,
            'type' => CalendarEventType::from($validated['type']),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'all_day' => (bool) $validated['allDay'],
            'location' => $validated['location'] ?: null,
            'recurrence' => CalendarRecurrence::from($validated['recurrence']),
            'recurrence_interval' => max(1, (int) $validated['recurrenceInterval']),
            'recurrence_until' => $validated['recurrence'] === CalendarRecurrence::None->value
                ? null
                : ($validated['recurrenceUntil'] !== ''
                    ? Carbon::parse($validated['recurrenceUntil'], CalendarEvent::PARISH_TIMEZONE)->toDateString()
                    : null),
        ];

        if ($this->editingEventId && $this->editingScope === 'occurrence') {
            $this->saveOccurrenceException($startsAt, $endsAt, $validated);
            Flux::toast(variant: 'success', text: 'This event was updated.');
        } elseif ($this->editingEventId) {
            $event = CalendarEvent::query()->findOrFail($this->editingEventId);
            $event->fill($payload);

            if ($event->isDirty(['starts_at', 'ends_at', 'all_day', 'recurrence', 'recurrence_interval'])) {
                $event->exceptions()->delete();
            }

            $event->save();
            Flux::toast(variant: 'success', text: 'Event updated.');
        } else {
            $payload['created_by'] = auth()->id();
            CalendarEvent::query()->create($payload);
            Flux::toast(variant: 'success', text: 'Event created.');
        }

        unset($this->monthOccurrences, $this->listOccurrences, $this->viewingEvent);
        Flux::modal('event-form')->close();
        $this->resetFormDefaults();
        $this->editingEventId = null;
        $this->editingScope = 'series';
        $this->editingOccurrenceStart = '';
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function saveOccurrenceException(Carbon $startsAt, Carbon $endsAt, array $validated): void
    {
        $event = CalendarEvent::query()->findOrFail($this->editingEventId);
        $original = Carbon::parse($this->editingOccurrenceStart)->utc();

        $differs = fn (mixed $value, mixed $series): mixed => $value === $series ? null : $value;

        CalendarEventException::query()->updateOrCreate(
            ['calendar_event_id' => $event->id, 'original_starts_at' => $original],
            [
                'is_cancelled' => false,
                'title' => $differs($validated['title'], $event->title),
                'description' => $differs((string) $validated['description'], (string) $event->description),
                'type' => $differs($validated['type'], $event->type->value),
                'location' => $differs((string) $validated['location'], (string) $event->location),
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ],
        );
    }

    public function deleteEvent(int $eventId, string $scope = 'series', string $occurrenceStart = ''): void
    {
        abort_unless($this->canManage(), 403);

        if ($scope === 'occurrence' && $occurrenceStart !== '') {
            CalendarEventException::query()->updateOrCreate(
                ['calendar_event_id' => $eventId, 'original_starts_at' => Carbon::parse($occurrenceStart)->utc()],
                ['is_cancelled' => true],
            );
            Flux::toast(variant: 'success', text: 'This event was deleted.');
        } else {
            CalendarEvent::query()->whereKey($eventId)->delete();
            Flux::toast(variant: 'success', text: 'Event deleted.');
        }

        $this->viewingEventId = null;
        $this->editingEventId = null;
        unset($this->monthOccurrences, $this->listOccurrences, $this->viewingEvent);

        Flux::modal('event-detail')->close();
        Flux::modal('event-form')->close();
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(CalendarEventType::class)],
            'allDay' => ['boolean'],
            'startsAt' => ['required', 'string'],
            'endsAt' => ['required', 'string'],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'recurrence' => ['required', Rule::enum(CalendarRecurrence::class)],
            'recurrenceInterval' => ['required', 'integer', 'min:1', 'max:52'],
            'recurrenceUntil' => ['nullable', 'string'],
        ];
    }

    private function resetFormDefaults(?string $date = null): void
    {
        $day = $date
            ? Carbon::parse($date, CalendarEvent::PARISH_TIMEZONE)->setTime(10, 0)
            : now()->timezone(CalendarEvent::PARISH_TIMEZONE)->addHour()->startOfHour();

        $this->title = '';
        $this->type = CalendarEventType::Other->value;
        $this->allDay = false;
        $this->startsAt = $day->format('Y-m-d\TH:i');
        $this->endsAt = $day->copy()->addHour()->format('Y-m-d\TH:i');
        $this->location = '';
        $this->description = '';
        $this->recurrence = CalendarRecurrence::None->value;
        $this->recurrenceInterval = 1;
        $this->recurrenceUntil = '';
        $this->resetValidation();
    }

    private function fillFromEvent(CalendarEvent $event): void
    {
        $start = $event->starts_at->timezone(CalendarEvent::PARISH_TIMEZONE);
        $end = $event->ends_at->timezone(CalendarEvent::PARISH_TIMEZONE);

        $this->title = $event->title;
        $this->type = $event->type->value;
        $this->allDay = $event->all_day;
        $this->startsAt = $event->all_day ? $start->format('Y-m-d') : $start->format('Y-m-d\TH:i');
        $this->endsAt = $event->all_day ? $end->copy()->subSecond()->format('Y-m-d') : $end->format('Y-m-d\TH:i');
        $this->location = (string) $event->location;
        $this->description = (string) $event->description;
        $this->recurrence = $event->recurrence->value;
        $this->recurrenceInterval = $event->recurrence_interval;
        $this->recurrenceUntil = $event->recurrence_until?->format('Y-m-d') ?? '';
        $this->resetValidation();
    }

    private function parseFormDateTime(string $value, bool $allDay, bool $start): Carbon
    {
        if ($allDay) {
            $local = Carbon::parse($value, CalendarEvent::PARISH_TIMEZONE)->startOfDay();

            return $start ? $local->utc() : $local->addDay()->utc();
        }

        return Carbon::parse($value, CalendarEvent::PARISH_TIMEZONE)->utc();
    }

    private function shortTime(\DateTimeInterface $time): string
    {
        return strtolower($time->format($time->format('i') === '00' ? 'ga' : 'g:ia'));
    }

    private function cursor(): Carbon
    {
        return Carbon::createFromFormat('Y-m', $this->cursorMonth, CalendarEvent::PARISH_TIMEZONE)->startOfMonth();
    }

    /**
     * @return Collection<int, array{event: CalendarEvent, starts_at: Carbon, ends_at: Carbon}>
     */
    #[Computed]
    public function monthOccurrences(): Collection
    {
        $monthStart = $this->cursor()->copy()->startOfMonth();
        $gridStart = $monthStart->copy()->startOfWeek(Carbon::SUNDAY);
        $gridEnd = $monthStart->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY)->endOfDay();

        return CalendarEvent::occurrencesBetween($gridStart->utc(), $gridEnd->utc());
    }

    /**
     * @return Collection<int, array{event: CalendarEvent, starts_at: Carbon, ends_at: Carbon}>
     */
    #[Computed]
    public function listOccurrences(): Collection
    {
        $monthStart = $this->cursor()->copy()->startOfMonth()->utc();
        $monthEnd = $this->cursor()->copy()->endOfMonth()->endOfDay()->utc();

        return CalendarEvent::occurrencesBetween($monthStart, $monthEnd);
    }

    /**
     * @return list<array{days: list<array{date: Carbon, inMonth: bool, isToday: bool}>, events: list<array{title: string, time: ?string, color: string, day: int, span: int, lane: int, eventId: int, occurrenceStart: string}>}>
     */
    #[Computed]
    public function weeks(): array
    {
        $monthStart = $this->cursor()->copy()->startOfMonth();
        $gridStart = $monthStart->copy()->startOfWeek(Carbon::SUNDAY);
        $gridEnd = $monthStart->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY);
        $today = now()->timezone(CalendarEvent::PARISH_TIMEZONE)->toDateString();

        $occurrencesByDate = $this->monthOccurrences
            ->groupBy(fn (array $occurrence): string => $occurrence['starts_at']->timezone(CalendarEvent::PARISH_TIMEZONE)->toDateString());

        $weeks = [];
        $cursor = $gridStart->copy();

        while ($cursor->lte($gridEnd)) {
            $days = [];

            for ($i = 0; $i < 7; $i++) {
                $date = $cursor->copy();
                $days[] = [
                    'date' => $date,
                    'inMonth' => $date->month === $monthStart->month,
                    'isToday' => $date->toDateString() === $today,
                ];
                $cursor = $cursor->addDay();
            }

            $events = [];
            $laneUsage = [];

            foreach ($days as $index => $day) {
                $key = $day['date']->toDateString();
                $dayEvents = $occurrencesByDate->get($key, collect());

                foreach ($dayEvents as $occurrence) {
                    /** @var CalendarEvent $event */
                    $event = $occurrence['event'];
                    $lane = 1;

                    while (isset($laneUsage[$index][$lane])) {
                        $lane++;
                    }

                    $laneUsage[$index][$lane] = true;

                    $events[] = [
                        'title' => $event->title,
                        'time' => $event->all_day
                            ? null
                            : $this->shortTime($occurrence['starts_at']->timezone(CalendarEvent::PARISH_TIMEZONE)),
                        'color' => $event->type->colorClass(),
                        'day' => $index + 1,
                        'span' => 1,
                        'lane' => $lane,
                        'eventId' => $event->id,
                        'occurrenceStart' => $occurrence['original_starts_at']->toIso8601String(),
                    ];
                }
            }

            $weeks[] = [
                'days' => $days,
                'events' => $events,
            ];
        }

        return $weeks;
    }

    #[Computed]
    public function viewingEvent(): ?CalendarEvent
    {
        if ($this->viewingEventId === null) {
            return null;
        }

        return CalendarEvent::query()->with('exceptions')->find($this->viewingEventId);
    }

    #[Computed]
    public function monthLabel(): string
    {
        return $this->cursor()->format('F Y');
    }

    #[Computed]
    public function subscribeUrl(): string
    {
        return route('calendar.ics');
    }

    #[Computed]
    public function webcalUrl(): string
    {
        return preg_replace('/^https?:/', 'webcal:', $this->subscribeUrl) ?? $this->subscribeUrl;
    }
}; ?>

<div>
    <flux:container class="space-y-8 py-10">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="space-y-2">
                <flux:heading size="2xl" level="1">Calendar</flux:heading>
                <flux:text>Parish services and events. Times are Eastern (Aiken, SC).</flux:text>
            </div>
            <div class="flex flex-wrap gap-2">
                <flux:dropdown>
                    <flux:button icon="share">Subscribe</flux:button>
                    <flux:menu>
                        <flux:menu.item :href="$this->webcalUrl" icon="calendar-days">Add to calendar app</flux:menu.item>
                        <flux:menu.item :href="$this->subscribeUrl" icon="arrow-down-tray">Download .ics</flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
                @if ($this->canManage())
                    <flux:button variant="primary" icon="plus" wire:click="openCreate">Add event</flux:button>
                @endif
            </div>
        </div>

        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-4 sm:grid sm:grid-cols-3">
                <div class="flex items-center gap-2">
                    <flux:button size="sm" icon="chevron-left" wire:click="previousPeriod" aria-label="Previous month" />
                    <flux:button size="sm" icon="chevron-right" wire:click="nextPeriod" aria-label="Next month" />
                    <flux:button size="sm" wire:click="goToToday" class="max-sm:hidden">Today</flux:button>
                </div>
                <flux:heading size="lg" class="sm:justify-self-center">{{ $this->monthLabel }}</flux:heading>
                <div class="inline-flex max-sm:w-full sm:justify-self-end rounded-lg border border-[var(--liturgical-border)] p-1">
                    <flux:button
                        size="sm"
                        :variant="$viewMode === 'month' ? 'primary' : 'ghost'"
                        wire:click="$set('viewMode', 'month')"
                        class="flex-1"
                    >Month</flux:button>
                    <flux:button
                        size="sm"
                        :variant="$viewMode === 'list' ? 'primary' : 'ghost'"
                        wire:click="$set('viewMode', 'list')"
                        class="flex-1"
                    >List</flux:button>
                </div>
            </div>

            @if ($viewMode === 'month')
                <div class="overflow-hidden rounded-xl border border-[var(--liturgical-border)] bg-white dark:bg-zinc-900">
                    <div class="grid grid-cols-7 divide-x divide-[var(--liturgical-border)] border-b border-[var(--liturgical-border)] bg-zinc-50 dark:bg-zinc-800">
                        @foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $day)
                            <div class="py-2 text-center text-sm font-medium">
                                <span class="sm:hidden">{{ $day[0] }}</span>
                                <span class="max-sm:hidden">{{ $day }}</span>
                            </div>
                        @endforeach
                    </div>

                    @foreach ($this->weeks as $week)
                        <div class="relative border-b border-[var(--liturgical-border)] last:border-b-0">
                            <div class="grid grid-cols-7 divide-x divide-[var(--liturgical-border)]">
                                @foreach ($week['days'] as $day)
                                    <div
                                        @class([
                                            'min-h-24 p-2 text-center text-sm font-medium',
                                            'bg-zinc-50 dark:bg-white/5' => $day['isToday'],
                                            'text-zinc-400 dark:text-zinc-500' => ! $day['inMonth'],
                                        ])
                                    >
                                        <div class="flex items-center justify-between gap-1">
                                            <span>{{ $day['date']->day }}</span>
                                            @if ($this->canManage())
                                                <button
                                                    type="button"
                                                    class="rounded p-0.5 text-zinc-400 hover:bg-zinc-100 hover:text-zinc-700 dark:hover:bg-zinc-800"
                                                    wire:click="openCreate('{{ $day['date']->toDateString() }}')"
                                                    aria-label="Add event on {{ $day['date']->toFormattedDateString() }}"
                                                >
                                                    <flux:icon name="plus" variant="micro" />
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <div class="pointer-events-none absolute inset-x-0 top-9 grid grid-cols-7 gap-y-1 px-0.5 pb-2">
                                @foreach ($week['events'] as $event)
                                    <button
                                        type="button"
                                        wire:click="openDetail({{ $event['eventId'] }}, '{{ $event['occurrenceStart'] }}')"
                                        class="pointer-events-auto mx-0.5 truncate rounded-md px-1 py-0.5 text-left text-xs font-medium text-white sm:mx-1 sm:px-1.5 {{ $event['color'] }}"
                                        style="grid-column: {{ $event['day'] }} / span {{ $event['span'] }}; grid-row: {{ $event['lane'] }}"
                                    >
                                        @if ($event['time'])
                                            <span class="opacity-90">{{ $event['time'] }}</span>
                                        @endif
                                        {{ $event['title'] }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                @if ($this->listOccurrences->isEmpty())
                    <flux:text>No events this month.</flux:text>
                @else
                    <div class="space-y-6">
                        @php
                            $grouped = $this->listOccurrences->groupBy(
                                fn (array $occurrence): string => $occurrence['starts_at']
                                    ->timezone(\App\Models\CalendarEvent::PARISH_TIMEZONE)
                                    ->format('l, F j, Y')
                            );
                        @endphp
                        @foreach ($grouped as $dateLabel => $occurrences)
                            <div class="space-y-2">
                                <flux:heading size="sm" class="font-semibold">{{ $dateLabel }}</flux:heading>
                                <div class="divide-y divide-[var(--liturgical-border)] rounded-xl border border-[var(--liturgical-border)]">
                                    @foreach ($occurrences as $occurrence)
                                        @php
                                            $event = $occurrence['event'];
                                            $start = $occurrence['starts_at']->timezone(\App\Models\CalendarEvent::PARISH_TIMEZONE);
                                            $end = $occurrence['ends_at']->timezone(\App\Models\CalendarEvent::PARISH_TIMEZONE);
                                            $timeLabel = $event->all_day
                                                ? 'All day'
                                                : $start->format('g:i A').' – '.$end->format('g:i A');
                                        @endphp
                                        <button
                                            type="button"
                                            class="flex w-full flex-col gap-1 px-4 py-3 text-left hover:bg-zinc-50 dark:hover:bg-white/5 sm:flex-row sm:items-center sm:gap-4"
                                            wire:click="openDetail({{ $event->id }}, '{{ $occurrence['original_starts_at']->toIso8601String() }}')"
                                        >
                                            <span class="w-44 shrink-0 text-sm text-zinc-500">{{ $timeLabel }}</span>
                                            <span class="flex min-w-0 flex-1 items-center gap-2 font-medium">
                                                <span class="size-2 shrink-0 rounded-full {{ $event->type->colorClass() }}"></span>
                                                <span class="truncate">{{ $event->title }}</span>
                                            </span>
                                            <span class="hidden text-sm text-zinc-500 md:inline">{{ $event->type->label() }}</span>
                                            <span class="hidden text-sm text-zinc-500 md:inline">{{ $event->location ?: '—' }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            @endif
        </div>
    </flux:container>

    <flux:modal name="event-detail" class="md:w-[28rem]">
        @if ($this->viewingEvent)
            @php
                $series = $this->viewingEvent;
                $originalStart = $this->viewingOccurrenceStart !== ''
                    ? \Illuminate\Support\Carbon::parse($this->viewingOccurrenceStart)->utc()
                    : $series->starts_at;
                $event = $series->forOccurrence($originalStart);
                $isEdited = $series->exceptionFor($originalStart) !== null;
                $occurrenceStart = $event->starts_at->timezone(\App\Models\CalendarEvent::PARISH_TIMEZONE);
                $occurrenceEnd = $event->ends_at->timezone(\App\Models\CalendarEvent::PARISH_TIMEZONE);
            @endphp
            <div class="space-y-4">
                <div class="space-y-1 pe-8">
                    <flux:heading size="lg">{{ $event->title }}</flux:heading>
                    <div class="flex items-center gap-2">
                        <span class="size-3 shrink-0 rounded-full {{ $event->type->colorClass() }}"></span>
                        <flux:badge size="sm" color="zinc">{{ $event->type->label() }}</flux:badge>
                    </div>
                </div>
                <div class="space-y-1">
                    <flux:text>
                        @if ($event->all_day)
                            {{ $occurrenceStart->toFormattedDateString() }} (all day)
                        @else
                            {{ $occurrenceStart->format('D, M j, Y g:i A') }} – {{ $occurrenceEnd->format('g:i A') }}
                        @endif
                    </flux:text>
                    @if ($event->isRecurring())
                        <flux:text size="sm">Repeats {{ $event->recurrence->label() }}{{ $isEdited ? ' · this event was edited' : '' }}</flux:text>
                    @endif
                    @if ($event->location)
                        <flux:text size="sm">{{ $event->location }}</flux:text>
                    @endif
                    @if ($event->description)
                        <flux:text class="whitespace-pre-wrap">{{ $event->description }}</flux:text>
                    @endif
                </div>
                <div class="flex flex-wrap gap-2">
                    <flux:modal.close>
                        <flux:button>Close</flux:button>
                    </flux:modal.close>
                    @if ($this->canManage())
                        @if ($event->isRecurring())
                            <flux:dropdown>
                                <flux:button icon-trailing="chevron-down">Edit</flux:button>
                                <flux:menu>
                                    <flux:menu.item wire:click="openEdit({{ $event->id }}, 'occurrence', '{{ $this->viewingOccurrenceStart }}')">This event</flux:menu.item>
                                    <flux:menu.item wire:click="openEdit({{ $event->id }}, 'series')">All events in the series</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                            <flux:dropdown>
                                <flux:button variant="danger" icon-trailing="chevron-down">Delete</flux:button>
                                <flux:menu>
                                    <flux:menu.item variant="danger" wire:click="deleteEvent({{ $event->id }}, 'occurrence', '{{ $this->viewingOccurrenceStart }}')" wire:confirm="Delete only this event?">This event</flux:menu.item>
                                    <flux:menu.item variant="danger" wire:click="deleteEvent({{ $event->id }}, 'series')" wire:confirm="Delete this entire event series?">All events in the series</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        @else
                            <flux:button wire:click="openEdit({{ $event->id }})">Edit</flux:button>
                            <flux:button variant="danger" wire:click="deleteEvent({{ $event->id }})" wire:confirm="Delete this event?">Delete</flux:button>
                        @endif
                    @endif
                </div>
            </div>
        @endif
    </flux:modal>

    @if ($this->canManage())
    <flux:modal name="event-form" class="md:w-[32rem]">
        <form wire:submit="saveEvent" class="space-y-5">
            <flux:heading size="lg">{{ $editingEventId ? ($editingScope === 'occurrence' ? 'Edit this event' : 'Edit event') : 'Add event' }}</flux:heading>
            @if ($editingScope === 'occurrence')
                <flux:text size="sm">Changes apply to this date only; the rest of the series is unchanged.</flux:text>
            @endif

            <flux:input wire:model="title" label="Title" required />

            <flux:select wire:model="type" label="Type">
                @foreach (\App\Enums\CalendarEventType::cases() as $eventType)
                    <flux:select.option :value="$eventType->value">{{ $eventType->label() }}</flux:select.option>
                @endforeach
            </flux:select>

            @if ($editingScope !== 'occurrence')
                <flux:switch wire:model.live="allDay" label="All day" />
            @endif

            @if ($allDay)
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input type="date" wire:model="startsAt" label="Start date" />
                    <flux:input type="date" wire:model="endsAt" label="End date" />
                </div>
            @else
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input type="datetime-local" wire:model="startsAt" label="Starts" />
                    <flux:input type="datetime-local" wire:model="endsAt" label="Ends" />
                </div>
            @endif

            <flux:input wire:model="location" label="Location" />
            <flux:textarea wire:model="description" label="Description" rows="3" />

            @if ($editingScope !== 'occurrence')
            <flux:select wire:model.live="recurrence" label="Repeats">
                @foreach (\App\Enums\CalendarRecurrence::cases() as $option)
                    <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>

            @if ($recurrence !== 'none')
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="recurrenceInterval" type="number" min="1" max="52" label="Every" description="Interval (weeks or months)" />
                    <flux:input wire:model="recurrenceUntil" type="date" label="Until" description="Optional end date" />
                </div>
                <flux:text size="sm">Editing here applies to the whole series.</flux:text>
            @endif
            @endif

            <div class="flex flex-wrap gap-2">
                <flux:modal.close>
                    <flux:button type="button">Cancel</flux:button>
                </flux:modal.close>
                <flux:spacer />
                <flux:button type="submit" variant="primary">Save</flux:button>
            </div>
        </form>
    </flux:modal>
    @endif
</div>
