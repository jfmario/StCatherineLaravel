<?php

namespace App\Ai\Data;

/**
 * One table the assistant may read: the columns and rows it is allowed to see.
 */
class SiteTable
{
    /**
     * @param  array<string, string>  $columns  Column name to description.
     * @param  array<string, string>  $expressions  SQL expressions for columns that are computed rather than stored.
     */
    public function __construct(
        public string $name,
        public string $description,
        public array $columns,
        public ?string $where = null,
        public array $expressions = [],
    ) {}
}
