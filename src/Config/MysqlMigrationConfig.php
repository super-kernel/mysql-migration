<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Config;

/** One set of migrations: the MySQL item that applies them, their directory, and the table that records them. */
final readonly class MysqlMigrationConfig
{
    /**
     * @param string $connection      The name of the MysqlConfig item that applies the migrations; it must name a
     *                                database, where the history table is kept
     * @param string $directory       The directory of the migration files, relative to the project root or absolute
     * @param string $table           The history table in the database of the MySQL item
     * @param int    $lockWaitTimeout Seconds that a statement may wait for a metadata lock during the run, which the
     *                                run sets as MySQL's lock_wait_timeout and restores afterwards
     */
    public function __construct(
        public string $connection,
        public string $directory = 'migrations',
        public string $table = 'super_kernel_migrations',
        public int    $lockWaitTimeout = 10,
    )
    {
    }
}
