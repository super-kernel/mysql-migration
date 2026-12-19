<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\File;

/**
 * A migration file of the directory, with its statements when it could be read and split.
 *
 * @internal
 */
final readonly class MigrationFile
{
    /**
     * @param string               $name       The file name, such as 1_create_notes.sql
     * @param list<Statement>|null $statements Null when the file is invalid; the directory reports why
     */
    public function __construct(
        public int    $version,
        public string $description,
        public string $name,
        public ?array $statements,
    )
    {
    }
}
