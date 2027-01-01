<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Exception;

use RuntimeException;

/** Reports a migration that cannot proceed, such as a missing directory or a server older than MySQL 8.0.19. */
final class MysqlMigrationException extends RuntimeException implements MysqlMigrationExceptionInterface
{
}
