<?php

namespace Database\Factories;

use App\Models\CalendarEvent;
use App\Models\CalendarEventException;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CalendarEventException>
 */
class CalendarEventExceptionFactory extends Factory
{
    protected $model = CalendarEventException::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'calendar_event_id' => CalendarEvent::factory()->weekly(),
            'original_starts_at' => now()->addWeek(),
            'is_cancelled' => false,
        ];
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes): array => ['is_cancelled' => true]);
    }
}
