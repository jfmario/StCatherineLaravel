<?php

namespace App\Enums;

enum FileType: string
{
    case Image = 'image';
    case Pdf = 'pdf';

    public static function fromMimeType(string $mimeType): ?self
    {
        return match (true) {
            str_starts_with($mimeType, 'image/') => self::Image,
            $mimeType === 'application/pdf' => self::Pdf,
            default => null,
        };
    }

    public function isImage(): bool
    {
        return $this === self::Image;
    }

    public function isPdf(): bool
    {
        return $this === self::Pdf;
    }

    public static function acceptedMimeTypes(): array
    {
        return [
            'image/jpeg',
            'image/jpg',
            'image/png',
            'image/gif',
            'image/svg+xml',
            'image/webp',
            'application/pdf',
        ];
    }
}
