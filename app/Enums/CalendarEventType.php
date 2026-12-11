<?php

namespace App\Enums;

enum CalendarEventType: string
{
    case DivineLiturgy = 'divine-liturgy';
    case Typika = 'typika';
    case Vespers = 'vespers';
    case Compline = 'compline';
    case MidnightOffice = 'midnight-office';
    case Orthros = 'orthros';
    case Hours = 'hours';
    case Event = 'event';
    case MensGroup = 'mens-group';
    case WomensGroup = 'womens-group';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::DivineLiturgy => 'Divine Liturgy',
            self::Typika => 'Typika',
            self::Vespers => 'Vespers',
            self::Compline => 'Compline',
            self::MidnightOffice => 'Midnight Office',
            self::Orthros => 'Orthros',
            self::Hours => 'Hours',
            self::Event => 'Event',
            self::MensGroup => "Men's Group",
            self::WomensGroup => "Women's Group",
            self::Other => 'Other',
        };
    }

    /**
     * Tailwind background class used on calendar event chips.
     */
    public function colorClass(): string
    {
        return match ($this) {
            self::DivineLiturgy => 'bg-amber-500',
            self::Typika => 'bg-yellow-300 text-yellow-950',
            self::Vespers => 'bg-red-600',
            self::Compline => 'bg-cyan-500',
            self::MidnightOffice => 'bg-purple-600',
            self::Orthros => 'bg-orange-500',
            self::Hours => 'bg-green-600',
            self::Event => 'bg-amber-800',
            self::MensGroup => 'bg-blue-600',
            self::WomensGroup => 'bg-pink-500',
            self::Other => 'bg-zinc-500',
        };
    }

    /**
     * Hex color for ICS CATEGORIES / X-COLOR hints.
     */
    public function hexColor(): string
    {
        return match ($this) {
            self::DivineLiturgy => '#F59E0B',
            self::Typika => '#FDE047',
            self::Vespers => '#DC2626',
            self::Compline => '#06B6D4',
            self::MidnightOffice => '#9333EA',
            self::Orthros => '#F97316',
            self::Hours => '#16A34A',
            self::Event => '#92400E',
            self::MensGroup => '#2563EB',
            self::WomensGroup => '#EC4899',
            self::Other => '#71717A',
        };
    }
}
