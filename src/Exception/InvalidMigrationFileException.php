<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Exception;

use RuntimeException;

/** Reports a migration file that cannot be split into statements, with the line where the problem starts. */
final class InvalidMigrationFileException extends RuntimeException implements MysqlMigrationExceptionInterface
{
}
