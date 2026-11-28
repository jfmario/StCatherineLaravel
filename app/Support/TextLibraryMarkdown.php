<?php

namespace App\Support;

use Illuminate\Support\Str;

class TextLibraryMarkdown
{
    /**
     * Render user-authored Markdown to HTML with raw HTML and unsafe links removed.
     * Single newlines render as line breaks, which matters for verse-like liturgical text.
     */
    public static function toHtml(?string $markdown): string
    {
        if (blank($markdown)) {
            return '';
        }

        return Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'renderer' => ['soft_break' => "<br />\n"],
        ]);
    }
}
