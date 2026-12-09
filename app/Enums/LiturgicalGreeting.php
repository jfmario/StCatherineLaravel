<?php

namespace App\Enums;

enum LiturgicalGreeting: string
{
    case Default = 'default';
    case Christmas = 'christmas';
    case Paschal = 'paschal';

    public function text(): string
    {
        return match ($this) {
            self::Default => 'Christ is in our midst! He is and ever shall be.',
            self::Christmas => 'Christ is born! Glorify Him.',
            self::Paschal => 'Christ is risen! He is risen indeed.',
        };
    }
}
