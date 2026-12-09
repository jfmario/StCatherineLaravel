<?php

namespace App\Enums;

enum CongregationBookletEntryType: string
{
    case TextLibrary = 'text_library';
    case PlainText = 'plain_text';
    case SpeakerText = 'speaker_text';
    case PrayerResponse = 'prayer_response';

    public function label(): string
    {
        return match ($this) {
            self::TextLibrary => 'Text Library',
            self::PlainText => 'Inline text',
            self::SpeakerText => 'Speaker and text',
            self::PrayerResponse => 'Prayer / response',
        };
    }
}
