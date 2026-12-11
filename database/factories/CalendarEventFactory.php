<?php

namespace Database\Factories;

use App\Enums\CalendarEventType;
use App\Enums\CalendarRecurrence;
use App\Models\CalendarEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<CalendarEvent>
 */
class CalendarEventFactory extends Factory
{
    protected $model = CalendarEvent::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startsAt = Carbon::parse($this->faker->dateTimeBetween('now', '+2 months'))
            ->timezone(CalendarEvent::PARISH_TIMEZONE)
            ->setTime(10, 0)
            ->utc();

        return [
            'title' => $this->faker->sentence(3),
            'description' => $this->faker->optional()->paragraph(),
            'type' => CalendarEventType::Other,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHour(),
            'all_day' => false,
            'location' => $this->faker->optional()->streetAddress(),
            'recurrence' => CalendarRecurrence::None,
            'recurrence_interval' => 1,
            'recurrence_until' => null,
            'created_by' => User::factory(),
        ];
    }

    public function type(CalendarEventType $type): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => $type,
            'title' => $type->label(),
        ]);
    }

    public function weekly(?Carbon $until = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'recurrence' => CalendarRecurrence::Weekly,
            'recurrence_interval' => 1,
            'recurrence_until' => $until,
        ]);
    }

    public function monthly(?Carbon $until = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'recurrence' => CalendarRecurrence::Monthly,
            'recurrence_interval' => 1,
            'recurrence_until' => $until,
        ]);
    }

    public function allDay(): static
    {
        return $this->state(function (array $attributes): array {
            $start = Carbon::parse($attributes['starts_at'])->timezone(CalendarEvent::PARISH_TIMEZONE)->startOfDay()->utc();

            return [
                'all_day' => true,
                'starts_at' => $start,
                'ends_at' => $start->copy()->addDay(),
            ];
        });
    }
}
