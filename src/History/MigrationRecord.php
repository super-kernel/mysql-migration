<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\History;

use SuperKernel\MysqlMigration\Constants\MigrationState;

/**
 * The record of one migration file in the history table.
 *
 * @internal
 */
final readonly class MigrationRecord
{
    /**
     * @param int         $applied    The number of leading statements of the file that took effect
     * @param string      $checksum   The checksum of those statements
     * @param string|null $error      Why the file failed at its next statement, when it did
     * @param string|null $finishedAt When the file was applied, as MySQL wrote it
     */
    public function __construct(
        public int            $version,
        public string         $description,
        public MigrationState $state,
        public int            $applied,
        public string         $checksum,
        public ?string        $error,
        public string         $startedAt,
        public ?string        $finishedAt,
    )
    {
    }
}
