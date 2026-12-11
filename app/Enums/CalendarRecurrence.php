<?php

namespace App\Enums;

enum CalendarRecurrence: string
{
    case None = 'none';
    case Weekly = 'weekly';
    case Monthly = 'monthly';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Does not repeat',
            self::Weekly => 'Weekly',
            self::Monthly => 'Monthly',
        };
    }
}
