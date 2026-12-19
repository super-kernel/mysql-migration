<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Fixture\Discovery;

use SuperKernel\Attribute\Configuration;
use SuperKernel\Contract\MultipleConfigInterface;
use SuperKernel\MysqlMigration\Config\MysqlMigrationConfig;

#[Configuration(MysqlMigrationConfig::class)]
final class SingleMigrationItem implements MultipleConfigInterface
{
    public int $calls = 0;

    #[Configuration]
    public function primary(): MysqlMigrationConfig
    {
        ++$this->calls;

        return new MysqlMigrationConfig('migration');
    }
}
