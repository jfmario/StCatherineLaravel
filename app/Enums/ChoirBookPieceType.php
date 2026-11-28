<?php

namespace App\Enums;

enum ChoirBookPieceType: string
{
    case Header = 'header';
    case TextLibrary = 'text_library';
    case MusicLibrary = 'music_library';
}
