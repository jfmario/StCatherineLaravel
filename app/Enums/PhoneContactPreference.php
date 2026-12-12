<?php

namespace App\Enums;

enum PhoneContactPreference: string
{
    case Call = 'call';
    case Text = 'text';

    public function label(): string
    {
        return match ($this) {
            self::Call => 'Call',
            self::Text => 'Text',
        };
    }
}
