<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Exception;

use InvalidArgumentException;
use Psr\Container\ContainerExceptionInterface;

/** Reports a MysqlMigrationConfig item that is invalid or that names an unusable MySQL item. */
final class InvalidMysqlMigrationConfigurationException extends InvalidArgumentException implements
    MysqlMigrationExceptionInterface,
    ContainerExceptionInterface
{
}
