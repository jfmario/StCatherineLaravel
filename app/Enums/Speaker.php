<?php

namespace App\Enums;

enum Speaker: string
{
    case Priest = 'priest';
    case DeaconOrPriest = 'deacon_or_priest';
    case PeopleAndChoir = 'people_and_choir';
    case Choir = 'choir';
    case Reader = 'reader';

    public function label(): string
    {
        return match ($this) {
            self::Priest => 'Priest',
            self::DeaconOrPriest => 'Deacon/Priest',
            self::PeopleAndChoir => 'People/Choir',
            self::Choir => 'Choir',
            self::Reader => 'Reader',
        };
    }
}
