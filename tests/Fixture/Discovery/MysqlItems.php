<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Fixture\Discovery;

use SuperKernel\Attribute\Configuration;
use SuperKernel\Contract\MultipleConfigInterface;
use SuperKernel\Mysql\Config\MysqlConfig;
use SuperKernel\MysqlMigration\Tests\Fixture\MysqlItem;

#[Configuration(MysqlConfig::class)]
final class MysqlItems implements MultipleConfigInterface
{
    public int $calls = 0;

    #[Configuration]
    public function migration(): MysqlConfig
    {
        ++$this->calls;

        return MysqlItem::create(host: 'mysql-service-that-does-not-exist.invalid');
    }
}
