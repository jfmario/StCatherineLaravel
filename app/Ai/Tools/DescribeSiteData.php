<?php

namespace App\Ai\Tools;

use App\Ai\Data\SiteDataCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class DescribeSiteData implements Tool
{
    public function __construct(private SiteDataCatalog $catalog) {}

    public function name(): string
    {
        return 'describe_site_data';
    }

    public function description(): string
    {
        return 'List the database tables and columns that query_site_data can read. Call this before writing a query.';
    }

    public function handle(Request $request): string
    {
        $lines = [];

        foreach ($this->catalog->tables() as $table) {
            $lines[] = "## {$table->name}\n{$table->description}";

            foreach ($table->columns as $column => $description) {
                $lines[] = rtrim("- {$column}: {$description}", ': ');
            }
        }

        return implode("\n", $lines);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
