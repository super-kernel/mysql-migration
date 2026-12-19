<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Config;

use Psr\Container\ContainerExceptionInterface;
use SuperKernel\Config\Exception\ConfigurationNotFoundException;
use SuperKernel\Contract\BasePathInterface;
use SuperKernel\Mysql\Config\MysqlOptionLoader;
use SuperKernel\MysqlMigration\Exception\InvalidMysqlMigrationConfigurationException;

use function rtrim;
use function sprintf;
use function str_contains;
use function str_starts_with;

/**
 * Resolves a migration item by name into its MySQL item, its database, and its directory.
 *
 * @internal
 */
final readonly class MigrationTargetResolver
{
    public function __construct(
        private MysqlMigrationOptionLoader $migrations,
        private MysqlOptionLoader          $mysql,
        private BasePathInterface          $basePath,
    )
    {
    }

    /**
     * @param string|null $name The migration item; null selects the default item
     *
     * @throws ContainerExceptionInterface When either item is missing or invalid, or the MySQL item names no database
     */
    public function resolve(?string $name): MigrationTarget
    {
        $config = $this->migrations->get($name);

        try {
            $mysql = $this->mysql->get($config->connection);
        } catch (ConfigurationNotFoundException $exception) {
            throw new InvalidMysqlMigrationConfigurationException(sprintf(
                'The MySQL migration item names the MySQL item %s, which is not declared.',
                $config->connection,
            ), 0, $exception);
        }

        $schema = $mysql->database ?? throw new InvalidMysqlMigrationConfigurationException(sprintf(
            'The MySQL item %s names no database, which MySQL migrations need for their history table.',
            $config->connection,
        ));
        $directory = $config->directory;

        // The project root is a phar:// directory inside a packaged application.
        if (!str_starts_with($directory, '/') && !str_contains($directory, '://')) {
            $directory = rtrim((string) $this->basePath, '/') . '/' . $directory;
        }

        return new MigrationTarget($config, $mysql, $directory, $schema);
    }
}
