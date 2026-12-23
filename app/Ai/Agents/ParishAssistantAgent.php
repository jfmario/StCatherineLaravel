<?php

namespace App\Ai\Agents;

use App\Ai\Tools\DescribeSiteData;
use App\Ai\Tools\GetCalendar;
use App\Ai\Tools\GetMusicPdfLink;
use App\Ai\Tools\QuerySiteData;
use App\Ai\Tools\ReadSitePage;
use App\Ai\Tools\SearchWeb;
use App\Models\CalendarEvent;
use Illuminate\Support\Facades\File;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;

class ParishAssistantAgent implements Agent, Conversational, HasTools
{
    use Promptable, RemembersConversations;

    /**
     * Every Markdown file in resources/agent, in filename order. Edit or add a file
     * there to change what the assistant does.
     */
    public function instructions(): string
    {
        $instructions = collect(File::glob(resource_path('agent/*.md')))
            ->sort()
            ->map(fn (string $path): string => trim(File::get($path)))
            ->implode("\n\n");

        $today = now(CalendarEvent::PARISH_TIMEZONE)->format('l, F j, Y');

        return "{$instructions}\n\nToday is {$today} (US Eastern time).";
    }

    /**
     * @return list<Tool>
     */
    public function tools(): iterable
    {
        return [
            app(DescribeSiteData::class),
            app(QuerySiteData::class),
            app(GetCalendar::class),
            app(GetMusicPdfLink::class),
            app(ReadSitePage::class),
            app(SearchWeb::class),
        ];
    }

    public function provider(): string
    {
        return 'bedrock';
    }

    public function model(): string
    {
        return config('assistant.model');
    }

    public function maxSteps(): int
    {
        return config('assistant.max_steps');
    }

    public function maxTokens(): int
    {
        return config('assistant.max_tokens');
    }

    public function timeout(): int
    {
        return config('assistant.timeout');
    }

    protected function maxConversationMessages(): int
    {
        return config('assistant.history_messages');
    }
}
