<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\File;

/**
 * The migration files of a directory and the problems found in it.
 *
 * @internal
 */
final readonly class MigrationFiles
{
    /**
     * @param array<int, MigrationFile> $files    The files keyed by version, in version order
     * @param list<string>              $problems What keeps the directory from being migrated, in the order found
     */
    public function __construct(public array $files, public array $problems)
    {
    }
}
