<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Fixture\Discovery;

use SuperKernel\Attribute\Configuration;
use SuperKernel\Contract\MultipleConfigInterface;
use SuperKernel\MysqlMigration\Config\MysqlMigrationConfig;

#[Configuration(MysqlMigrationConfig::class)]
final class SeveralMigrationItems implements MultipleConfigInterface
{
    #[Configuration]
    public function primary(): MysqlMigrationConfig
    {
        return new MysqlMigrationConfig('migration');
    }

    #[Configuration]
    public function archive(): MysqlMigrationConfig
    {
        return new MysqlMigrationConfig('migration', 'sql/archive');
    }
}
