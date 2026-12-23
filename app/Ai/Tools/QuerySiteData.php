<?php

namespace App\Ai\Tools;

use App\Ai\Data\ReadOnlyQueryGuard;
use App\Ai\Data\UnsafeQueryException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class QuerySiteData implements Tool
{
    public function __construct(private ReadOnlyQueryGuard $guard) {}

    public function name(): string
    {
        return 'query_site_data';
    }

    public function description(): string
    {
        $dialect = DB::connection()->getDriverName() === 'pgsql' ? 'PostgreSQL' : 'SQLite';

        return "Run one read-only {$dialect} SELECT against the website's content and get JSON rows back. "
            .'Do not use comments, semicolons or double quotes, and name tables without a schema.';
    }

    public function handle(Request $request): string
    {
        try {
            $result = $this->guard->run((string) $request->string('sql'));
        } catch (UnsafeQueryException $exception) {
            return 'Query refused: '.$exception->getMessage();
        } catch (QueryException $exception) {
            return 'Query failed: '.Str::limit($exception->getPrevious()?->getMessage() ?? 'unknown error', 300);
        }

        return Str::limit(
            (string) json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            (int) config('assistant.query.max_characters'),
            ' [output cut off: select fewer columns or rows]',
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'sql' => $schema->string()->description('A single SELECT or WITH query.')->required(),
        ];
    }
}
