<?php

namespace App\Ai\Tools;

use Aws\BedrockAgentCore\BedrockAgentCoreClient;
use Aws\Exception\AwsException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class SearchWeb implements Tool
{
    private const MAX_QUERY_LENGTH = 200;

    public function __construct(private BedrockAgentCoreClient $client) {}

    public function name(): string
    {
        return 'search_web';
    }

    public function description(): string
    {
        return 'Search the web for Orthodox Christian theology, liturgy, history and related current information. Returns titles, links and text extracts.';
    }

    public function handle(Request $request): string
    {
        $query = trim(Str::substr((string) $request->string('query'), 0, self::MAX_QUERY_LENGTH));

        if ($query === '') {
            return 'Provide a search query.';
        }

        try {
            $response = $this->client->invokeWebSearch([
                'webSearchId' => 'web-search.v1',
                'searchQuery' => $query,
                'maxResults' => (int) config('assistant.web_search.max_results'),
            ]);
        } catch (AwsException $exception) {
            report($exception);

            return 'Web search is unavailable right now.';
        }

        $results = array_map(fn (array $result): array => array_filter([
            'title' => $result['title'] ?? null,
            'url' => $result['url'] ?? null,
            'published' => isset($result['publishedAt']) ? (string) $result['publishedAt'] : null,
            'text' => Str::limit($result['text'] ?? '', 1500),
        ]), $response['results'] ?? []);

        return $results === []
            ? 'No results.'
            : (string) json_encode($results, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Search text, at most '.self::MAX_QUERY_LENGTH.' characters.')->required(),
        ];
    }
}
