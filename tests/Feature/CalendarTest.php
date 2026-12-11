<?php

use App\Enums\CalendarEventType;
use App\Enums\CalendarRecurrence;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\CalendarEvent;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

test('the calendar page is publicly accessible', function () {
    $this->get(route('calendar'))
        ->assertOk()
        ->assertSee('Calendar')
        ->assertDontSee('Add event');
});

test('managers see add event controls on the calendar page', function () {
    $manager = User::factory()->create()->givePermissionTo(PermissionName::ManageCalendar->value);

    $this->actingAs($manager)
        ->get(route('calendar'))
        ->assertOk()
        ->assertSee('Add event');
});

test('council role receives manage-calendar after seeding', function () {
    $council = User::factory()->create()->assignRole(RoleName::Council);

    expect($council->can(PermissionName::ManageCalendar->value))->toBeTrue();
});

test('manage-calendar permission is listed for admins', function () {
    expect(Permission::query()->where('name', PermissionName::ManageCalendar->value)->exists())->toBeTrue();
});

test('guests cannot create events through the calendar component', function () {
    Livewire::test('pages::calendar')
        ->call('openCreate')
        ->assertForbidden();
});

test('users without permission cannot create events', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test('pages::calendar')
        ->call('openCreate')
        ->assertForbidden();
});

test('managers can create update and delete events', function () {
    $manager = User::factory()->create()->givePermissionTo(PermissionName::ManageCalendar->value);

    $starts = Carbon::parse('2026-12-20 10:00', CalendarEvent::PARISH_TIMEZONE);
    $ends = $starts->copy()->addHour();

    Livewire::actingAs($manager)
        ->test('pages::calendar')
        ->set('cursorMonth', '2026-12')
        ->call('openCreate')
        ->set('title', 'Divine Liturgy')
        ->set('type', CalendarEventType::DivineLiturgy->value)
        ->set('allDay', false)
        ->set('startsAt', $starts->format('Y-m-d\TH:i'))
        ->set('endsAt', $ends->format('Y-m-d\TH:i'))
        ->set('location', 'Parish temple')
        ->set('description', 'Sunday service')
        ->set('recurrence', CalendarRecurrence::None->value)
        ->call('saveEvent')
        ->assertHasNoErrors();

    $event = CalendarEvent::query()->first();

    expect($event)->not->toBeNull()
        ->and($event->title)->toBe('Divine Liturgy')
        ->and($event->type)->toBe(CalendarEventType::DivineLiturgy)
        ->and($event->location)->toBe('Parish temple')
        ->and($event->created_by)->toBe($manager->id);

    Livewire::actingAs($manager)
        ->test('pages::calendar')
        ->call('openEdit', $event->id)
        ->set('title', 'Festal Liturgy')
        ->call('saveEvent')
        ->assertHasNoErrors();

    expect($event->fresh()->title)->toBe('Festal Liturgy');

    Livewire::actingAs($manager)
        ->test('pages::calendar')
        ->call('deleteEvent', $event->id)
        ->assertHasNoErrors();

    expect(CalendarEvent::query()->count())->toBe(0);
});

test('weekly recurring events expand across the month window', function () {
    $start = Carbon::parse('2026-12-06 16:00', CalendarEvent::PARISH_TIMEZONE)->utc();

    CalendarEvent::factory()->create([
        'title' => 'Weekly Liturgy',
        'type' => CalendarEventType::DivineLiturgy,
        'starts_at' => $start,
        'ends_at' => $start->copy()->addHour(),
        'recurrence' => CalendarRecurrence::Weekly,
        'recurrence_interval' => 1,
        'recurrence_until' => '2026-12-27',
    ]);

    $from = Carbon::parse('2026-12-01', CalendarEvent::PARISH_TIMEZONE)->startOfDay()->utc();
    $to = Carbon::parse('2026-12-31', CalendarEvent::PARISH_TIMEZONE)->endOfDay()->utc();

    $occurrences = CalendarEvent::occurrencesBetween($from, $to);

    expect($occurrences)->toHaveCount(4)
        ->and($occurrences->map(fn (array $row) => $row['starts_at']->timezone(CalendarEvent::PARISH_TIMEZONE)->toDateString())->all())
        ->toBe(['2026-12-06', '2026-12-13', '2026-12-20', '2026-12-27']);
});

test('the ics feed is public and includes event details and rrules', function () {
    $start = Carbon::parse('2026-12-06 16:00', CalendarEvent::PARISH_TIMEZONE)->utc();

    CalendarEvent::factory()->create([
        'title' => 'Subscribe Liturgy',
        'type' => CalendarEventType::DivineLiturgy,
        'starts_at' => $start,
        'ends_at' => $start->copy()->addHour(),
        'recurrence' => CalendarRecurrence::Weekly,
        'recurrence_interval' => 1,
        'recurrence_until' => '2027-03-01',
    ]);

    $response = $this->get(route('calendar.ics'));

    $response->assertOk()
        ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
        ->assertSee('BEGIN:VCALENDAR', false)
        ->assertSee('SUMMARY:Subscribe Liturgy', false)
        ->assertSee('RRULE:FREQ=WEEKLY', false)
        ->assertSee('CATEGORIES:Divine Liturgy', false);
});

test('home and site navigation link to the calendar', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee(route('calendar'), false);

    $this->get(route('calendar'))
        ->assertOk()
        ->assertSee('Calendar', false);
});

function weeklyLiturgy(): CalendarEvent
{
    $start = Carbon::parse('2026-12-06 16:00', CalendarEvent::PARISH_TIMEZONE)->utc();

    return CalendarEvent::factory()->weekly(Carbon::parse('2026-12-27'))->create([
        'title' => 'Weekly Liturgy',
        'starts_at' => $start,
        'ends_at' => $start->copy()->addHour(),
    ]);
}

function decemberOccurrenceDates(): array
{
    $from = Carbon::parse('2026-12-01', CalendarEvent::PARISH_TIMEZONE)->startOfDay()->utc();
    $to = Carbon::parse('2026-12-31', CalendarEvent::PARISH_TIMEZONE)->endOfDay()->utc();

    return CalendarEvent::occurrencesBetween($from, $to)
        ->map(fn (array $row) => $row['starts_at']->timezone(CalendarEvent::PARISH_TIMEZONE)->format('m-d H:i').' '.$row['event']->title)
        ->all();
}

test('managers can delete a single occurrence of a series', function () {
    $manager = User::factory()->create()->givePermissionTo(PermissionName::ManageCalendar->value);
    $event = weeklyLiturgy();
    $second = $event->starts_at->copy()->addWeek();

    Livewire::actingAs($manager)
        ->test('pages::calendar')
        ->call('deleteEvent', $event->id, 'occurrence', $second->toIso8601String())
        ->assertHasNoErrors();

    expect(decemberOccurrenceDates())->toBe([
        '12-06 16:00 Weekly Liturgy',
        '12-20 16:00 Weekly Liturgy',
        '12-27 16:00 Weekly Liturgy',
    ])->and(CalendarEvent::query()->count())->toBe(1);
});

test('managers can edit and move a single occurrence of a series', function () {
    $manager = User::factory()->create()->givePermissionTo(PermissionName::ManageCalendar->value);
    $event = weeklyLiturgy();
    $second = $event->starts_at->copy()->addWeek();

    Livewire::actingAs($manager)
        ->test('pages::calendar')
        ->call('openEdit', $event->id, 'occurrence', $second->toIso8601String())
        ->assertSet('editingScope', 'occurrence')
        ->assertSet('startsAt', '2026-12-13T16:00')
        ->set('title', 'Festal Liturgy')
        ->set('startsAt', '2026-12-14T18:30')
        ->set('endsAt', '2026-12-14T19:30')
        ->call('saveEvent')
        ->assertHasNoErrors();

    expect(decemberOccurrenceDates())->toBe([
        '12-06 16:00 Weekly Liturgy',
        '12-14 18:30 Festal Liturgy',
        '12-20 16:00 Weekly Liturgy',
        '12-27 16:00 Weekly Liturgy',
    ])->and($event->fresh()->title)->toBe('Weekly Liturgy');
});

test('editing the whole series clears its single-occurrence exceptions only when the schedule changes', function () {
    $manager = User::factory()->create()->givePermissionTo(PermissionName::ManageCalendar->value);
    $event = weeklyLiturgy();
    $event->exceptions()->create(['original_starts_at' => $event->starts_at->copy()->addWeek(), 'is_cancelled' => true]);

    Livewire::actingAs($manager)
        ->test('pages::calendar')
        ->call('openEdit', $event->id, 'series')
        ->set('title', 'Renamed')
        ->call('saveEvent');

    expect($event->exceptions()->count())->toBe(1);

    Livewire::actingAs($manager)
        ->test('pages::calendar')
        ->call('openEdit', $event->id, 'series')
        ->set('startsAt', '2026-12-06T17:00')
        ->set('endsAt', '2026-12-06T18:00')
        ->call('saveEvent');

    expect($event->exceptions()->count())->toBe(0);
});

test('users without permission cannot change a single occurrence', function () {
    $event = weeklyLiturgy();

    Livewire::actingAs(User::factory()->create())
        ->test('pages::calendar')
        ->call('deleteEvent', $event->id, 'occurrence', $event->starts_at->toIso8601String())
        ->assertForbidden();
});

test('the ics feed exports cancelled and edited occurrences', function () {
    $event = weeklyLiturgy();
    $event->exceptions()->create(['original_starts_at' => $event->starts_at->copy()->addWeek(), 'is_cancelled' => true]);
    $event->exceptions()->create([
        'original_starts_at' => $event->starts_at->copy()->addWeeks(2),
        'title' => 'Festal Liturgy',
        'starts_at' => $event->starts_at->copy()->addWeeks(2)->addHour(),
        'ends_at' => $event->starts_at->copy()->addWeeks(2)->addHours(2),
    ]);

    $body = $this->get(route('calendar.ics'))->getContent();

    expect($body)
        ->toContain('EXDATE;TZID=America/New_York:20261213T160000')
        ->toContain('RECURRENCE-ID;TZID=America/New_York:20261220T160000')
        ->toContain('SUMMARY:Festal Liturgy')
        ->and(substr_count($body, 'RRULE:'))->toBe(1);
});
