<?php

namespace App\Enums;

enum TextComponentType: string
{
    case Header = 'header';
    case PlainText = 'plain_text';
    case SpeakerText = 'speaker_text';
    case PrayerResponse = 'prayer_response';

    public function label(): string
    {
        return match ($this) {
            self::Header => 'Header',
            self::PlainText => 'Plain text',
            self::SpeakerText => 'Speaker and text',
            self::PrayerResponse => 'Prayer / response',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Header => 'hashtag',
            self::PlainText => 'bars-3-bottom-left',
            self::SpeakerText => 'chat-bubble-left',
            self::PrayerResponse => 'arrows-right-left',
        };
    }

    public function usesSpeaker(): bool
    {
        return $this === self::SpeakerText || $this === self::PrayerResponse;
    }

    public function hasResponse(): bool
    {
        return $this === self::PrayerResponse;
    }
}
