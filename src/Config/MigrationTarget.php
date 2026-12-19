<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Config;

use SuperKernel\Mysql\Config\MysqlConfig;

/**
 * A migration item resolved for a command: the item, its MySQL item, its directory, and its database.
 *
 * @internal
 */
final readonly class MigrationTarget
{
    /**
     * @param string $directory The directory of the migration files, resolved against the project root
     * @param string $schema    The database of the MySQL item, which holds the history table
     */
    public function __construct(
        public MysqlMigrationConfig $config,
        public MysqlConfig          $mysql,
        public string               $directory,
        public string               $schema,
    )
    {
    }
}
