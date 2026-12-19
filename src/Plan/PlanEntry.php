<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Plan;

use SuperKernel\MysqlMigration\Constants\EntryState;
use SuperKernel\MysqlMigration\File\MigrationFile;
use SuperKernel\MysqlMigration\History\MigrationRecord;

/**
 * One version of a set of migrations: its file, its record, and how they compare.
 *
 * @internal
 */
final readonly class PlanEntry
{
    /**
     * @param MigrationFile|null   $file   Null when the recorded file is missing
     * @param MigrationRecord|null $record Null when the file is pending
     */
    public function __construct(
        public int              $version,
        public string           $description,
        public EntryState       $state,
        public ?MigrationFile   $file,
        public ?MigrationRecord $record,
    )
    {
    }
}
