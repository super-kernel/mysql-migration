<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Config;

use SuperKernel\MysqlMigration\Exception\InvalidMysqlMigrationConfigurationException;

use function preg_match;
use function str_contains;

/**
 * Validates a migration item without replacing the application's configuration object.
 *
 * @internal
 */
final class MysqlMigrationOptionValidator
{
    /** @throws InvalidMysqlMigrationConfigurationException When a setting is invalid */
    public static function validate(MysqlMigrationConfig $config): void
    {
        if ('' === $config->connection || str_contains($config->connection, "\0")) {
            throw new InvalidMysqlMigrationConfigurationException(
                'The MySQL migration item must name its MySQL item, without NUL bytes, in connection.',
            );
        }

        if ('' === $config->directory || str_contains($config->directory, "\0")) {
            throw new InvalidMysqlMigrationConfigurationException(
                'The MySQL migration directory must be non-empty and contain no NUL bytes.',
            );
        }

        // The table is written into the statements of the history; \z refuses a final newline.
        if (1 !== preg_match('/^[A-Za-z0-9_$]{1,64}\z/', $config->table)) {
            throw new InvalidMysqlMigrationConfigurationException(
                'The MySQL migration table must be 1 to 64 letters, digits, underscores, or dollar signs.',
            );
        }

        if (1 > $config->lockWaitTimeout || 31536000 < $config->lockWaitTimeout) {
            throw new InvalidMysqlMigrationConfigurationException(
                'The MySQL migration lock wait timeout must be between 1 and 31536000 seconds.',
            );
        }
    }
}
