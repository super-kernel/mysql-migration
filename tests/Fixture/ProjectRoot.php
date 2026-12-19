<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Fixture;

use SuperKernel\Contract\BasePathInterface;

final readonly class ProjectRoot implements BasePathInterface
{
    /** @param non-empty-string $path */
    public function __construct(private string $path)
    {
    }

    public function __toString(): string
    {
        return $this->path;
    }
}
