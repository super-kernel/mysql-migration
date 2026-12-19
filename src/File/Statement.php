<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\File;

/**
 * One statement of a migration file as MySQL receives it, without its comments.
 *
 * @internal
 */
final readonly class Statement
{
    /** @param int $line The line of the file where the statement starts */
    public function __construct(public string $sql, public int $line)
    {
    }
}
