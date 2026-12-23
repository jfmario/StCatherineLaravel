<?php

namespace App\Ai\Tools;

use App\Http\Controllers\HomeController;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Livewire\Livewire;

/**
 * Public pages whose text lives in Blade rather than in the database.
 * Only add pages that show the same content to every visitor.
 */
class ReadSitePage implements Tool
{
    private const PAGES = ['home', 'contact', 'acts'];

    public function name(): string
    {
        return 'read_site_page';
    }

    public function description(): string
    {
        return 'Read the text of a public page. "about" is the about page; "contact" is the contact form; "acts" is the food pantry ministry.';
    }

    public function handle(Request $request): string
    {
        $html = match ((string) $request->string('page')) {
            'home' => app()->call(HomeController::class)->render(),
            'contact' => Livewire::mount('pages::contact'),
            'acts' => Livewire::mount('pages::acts-food-pantry'),
            default => null,
        };

        if ($html === null) {
            return 'Unknown page. Choose one of: '.implode(', ', self::PAGES).'.';
        }

        if (preg_match('/<main\b[^>]*>(.*)<\/main>/s', $html, $main) === 1) {
            $html = $main[1];
        }

        $html = (string) preg_replace('/<(script|style|svg)\b.*?<\/\1>/s', '', $html);

        return trim((string) preg_replace('/\s*\n\s*/', "\n", html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $schema->string()->enum(self::PAGES)->required(),
        ];
    }
}
