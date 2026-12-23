<?php

namespace App\Ai\Data;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * Runs SQL written by the model against the application database.
 *
 * There is no database role behind this guard, so it denies by default: the SQL is
 * tokenized and anything unrecognised is refused, and every allowed table name is
 * redefined as a filtered CTE so that only permitted columns and rows are visible.
 */
class ReadOnlyQueryGuard
{
    private const FORBIDDEN_WORDS = [
        'insert', 'update', 'delete', 'drop', 'alter', 'create', 'truncate', 'grant', 'revoke', 'copy',
        'call', 'execute', 'prepare', 'deallocate', 'vacuum', 'explain', 'listen', 'notify', 'lock',
        'set', 'reset', 'begin', 'commit', 'rollback', 'savepoint', 'attach', 'detach', 'pragma',
        'reindex', 'recursive', 'into', 'for', 'returning', 'merge', 'table', 'only', 'tablesample',
        'user', 'current_user', 'session_user', 'system_user', 'current_role', 'current_schema',
        'current_catalog', 'regclass', 'regproc', 'regprocedure', 'regoper', 'regoperator', 'regtype',
        'regrole', 'regnamespace', 'regconfig', 'regdictionary', 'regcollation',
    ];

    /** Keywords that may be followed by an opening parenthesis. */
    private const KEYWORDS_BEFORE_PARENTHESIS = [
        'all', 'and', 'any', 'as', 'between', 'by', 'case', 'distinct', 'else', 'except', 'exists',
        'filter', 'from', 'having', 'ilike', 'in', 'intersect', 'is', 'join', 'lateral', 'like', 'limit',
        'materialized', 'not', 'offset', 'on', 'or', 'over', 'select', 'some', 'then', 'union', 'using',
        'values', 'when', 'where', 'with',
    ];

    private const ALLOWED_FUNCTIONS = [
        'abs', 'avg', 'cast', 'ceil', 'ceiling', 'coalesce', 'concat', 'concat_ws', 'count', 'date',
        'date_part', 'date_trunc', 'datetime', 'dense_rank', 'extract', 'first_value', 'floor',
        'greatest', 'group_concat', 'ifnull', 'iif', 'instr', 'json_array_length', 'json_extract',
        'json_extract_path_text', 'julianday', 'lag', 'last_value', 'lead', 'least', 'left', 'length',
        'lower', 'ltrim', 'max', 'min', 'now', 'nullif', 'numeric', 'position', 'rank', 'replace',
        'right', 'round', 'row_number', 'rtrim', 'strftime', 'string_agg', 'strpos', 'substr',
        'substring', 'sum', 'to_char', 'trim', 'upper', 'varchar',
    ];

    private const SYSTEM_SCHEMAS = ['public', 'main', 'temp', 'pg_catalog', 'information_schema'];

    public function __construct(private SiteDataCatalog $catalog) {}

    /**
     * @return array{rows: list<array<string, mixed>>, truncated: bool}
     *
     * @throws UnsafeQueryException
     */
    public function run(string $sql): array
    {
        $sql = rtrim(trim($sql), "; \n\r\t");

        $this->assertSafe($sql);

        $connection = DB::connection();
        $maxRows = (int) config('assistant.query.max_rows');
        $statement = $this->wrap($connection, $sql, $maxRows + 1);

        $rows = $this->readOnly($connection, fn (): array => $connection->select($statement));

        return [
            'rows' => array_map(fn (object $row): array => (array) $row, array_slice($rows, 0, $maxRows)),
            'truncated' => count($rows) > $maxRows,
        ];
    }

    /**
     * @throws UnsafeQueryException
     */
    private function assertSafe(string $sql): void
    {
        $tokens = $this->tokenize($sql);

        if (! in_array($tokens[0] ?? null, ['select', 'with'], true)) {
            throw new UnsafeQueryException('Only a single SELECT or WITH query is allowed.');
        }

        $schema = DB::connection()->getSchemaBuilder();
        $allowedTables = array_map(fn (SiteTable $table): string => $table->name, $this->catalog->tables());
        $forbiddenTables = array_diff(
            array_map(strtolower(...), array_column([...$schema->getTables(), ...$schema->getViews()], 'name')),
            $allowedTables,
        );
        $schemaNames = [...self::SYSTEM_SCHEMAS, ...array_map(strtolower(...), array_column($schema->getSchemas(), 'name'))];

        foreach ($tokens as $index => $token) {
            if (! preg_match('/^[a-z_]/', $token)) {
                continue;
            }

            $next = $tokens[$index + 1] ?? null;

            if (in_array($token, self::FORBIDDEN_WORDS, true) || preg_match('/^(pg_|sqlite|pragma_)/', $token)) {
                throw new UnsafeQueryException("\"{$token}\" is not allowed.");
            }

            if (in_array($token, $forbiddenTables, true)) {
                throw new UnsafeQueryException("The table \"{$token}\" is not available. Call describe_site_data to see what is.");
            }

            if ($next === '.' && in_array($token, $schemaNames, true)) {
                throw new UnsafeQueryException('Use table names without a schema prefix.');
            }

            if ($next === '(' && ! in_array($token, self::ALLOWED_FUNCTIONS, true) && ! in_array($token, self::KEYWORDS_BEFORE_PARENTHESIS, true)) {
                throw new UnsafeQueryException("The function \"{$token}\" is not allowed.");
            }
        }
    }

    /**
     * Split into lower-cased words and punctuation. String literals are kept as a
     * single "'" token so their contents are never mistaken for SQL.
     *
     * @return list<string>
     *
     * @throws UnsafeQueryException
     */
    private function tokenize(string $sql): array
    {
        $pattern = <<<'REGEX'
            /\G(?:
                (?<space>\s+)
              | (?<string>'(?:[^']|'')*')
              | (?<comment>--|\/\*)
              | (?<word>[A-Za-z_][A-Za-z0-9_]*)
              | (?<number>\d+(?:\.\d+)?)
              | (?<symbol>::|[(),.=<>!+\-*\/%|~^])
            )/x
            REGEX;

        $tokens = [];
        $offset = 0;
        $length = strlen($sql);

        while ($offset < $length) {
            if (preg_match($pattern, $sql, $match, PREG_UNMATCHED_AS_NULL, $offset) !== 1 || isset($match['comment'])) {
                throw new UnsafeQueryException('The query contains characters that are not allowed: no comments, semicolons, double quotes, brackets or parameters.');
            }

            $offset += strlen($match[0]);

            if (isset($match['space'])) {
                continue;
            }

            // Prefixed literals such as E'...' change how the string is read.
            if (isset($match['word']) && in_array(strtolower($match['word']), ['b', 'e', 'n', 'u', 'x'], true) && ($sql[$offset] ?? '') === "'") {
                throw new UnsafeQueryException('Prefixed string literals are not allowed.');
            }

            $tokens[] = isset($match['string']) ? "'" : strtolower($match[0]);
        }

        return $tokens;
    }

    /**
     * The CTEs are materialized so the model's own conditions are never evaluated
     * against rows that the filters exclude.
     */
    private function wrap(Connection $connection, string $sql, int $limit): string
    {
        $schema = $connection->getDriverName() === 'sqlite' ? 'main' : 'public';

        $views = array_map(function (SiteTable $table) use ($schema): string {
            $columns = implode(', ', array_map(
                fn (string $column): string => isset($table->expressions[$column])
                    ? "{$table->expressions[$column]} AS {$column}"
                    : $column,
                array_keys($table->columns),
            ));
            $where = $table->where === null ? '' : " WHERE {$table->where}";

            return "{$table->name} AS MATERIALIZED (SELECT {$columns} FROM {$schema}.{$table->name}{$where})";
        }, $this->catalog->tables());

        return 'WITH '.implode(', ', $views)." SELECT * FROM ({$sql}) AS assistant_query LIMIT {$limit}";
    }

    /**
     * @param  callable(): array<int, object>  $query
     * @return array<int, object>
     */
    private function readOnly(Connection $connection, callable $query): array
    {
        $driver = $connection->getDriverName();

        $connection->beginTransaction();

        try {
            if ($driver === 'pgsql') {
                $connection->statement('SET TRANSACTION READ ONLY');
                $connection->statement('SET LOCAL statement_timeout = '.(int) config('assistant.query.timeout_ms'));
            } elseif ($driver === 'sqlite') {
                $connection->statement('PRAGMA query_only = ON');
            }

            return $query();
        } finally {
            $connection->rollBack();

            if ($driver === 'sqlite') {
                $connection->statement('PRAGMA query_only = OFF');
            }
        }
    }
}
