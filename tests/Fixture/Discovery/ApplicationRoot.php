<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Fixture\Discovery;

use SuperKernel\Attribute\Provider;
use SuperKernel\Contract\BasePathInterface;

#[Provider(BasePathInterface::class)]
final class ApplicationRoot implements BasePathInterface
{
    public function __toString(): string
    {
        return '/srv/app';
    }
}
