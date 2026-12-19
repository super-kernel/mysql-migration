<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Config;

use Psr\Container\ContainerExceptionInterface;
use SuperKernel\Config\Exception\ConfigurationNotFoundException;
use SuperKernel\Contract\ConfigInterface;
use SuperKernel\MysqlMigration\Exception\InvalidMysqlMigrationConfigurationException;

use function sprintf;

/**
 * Applies migration validation to named items owned and retained by Config.
 *
 * @internal
 */
final readonly class MysqlMigrationOptionLoader
{
    public function __construct(private ConfigInterface $config)
    {
    }

    /**
     * @return MysqlMigrationConfig The unchanged Config-owned item; null selects its declared default
     *
     * @throws ContainerExceptionInterface When no item is declared, none has the name, several have no default, or the
     *                                     item is invalid
     */
    public function get(?string $name = null): MysqlMigrationConfig
    {
        if (!$this->config->has(MysqlMigrationConfig::class)) {
            throw new ConfigurationNotFoundException(
                'No MySQL migration item is declared; declare a MysqlMigrationConfig with #[Configuration].',
            );
        }

        $configuration = $this->config->get(MysqlMigrationConfig::class, $name)
            ?? throw new ConfigurationNotFoundException(sprintf('No MySQL migration item is named %s.', $name));

        if (!$configuration instanceof MysqlMigrationConfig) {
            throw new InvalidMysqlMigrationConfigurationException(
                'The MySQL migration item must be a MysqlMigrationConfig.',
            );
        }

        MysqlMigrationOptionValidator::validate($configuration);

        return $configuration;
    }
}
