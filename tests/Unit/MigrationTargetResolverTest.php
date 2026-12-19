<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Unit;

use PHPUnit\Framework\TestCase;
use stdClass;
use SuperKernel\Config\Exception\ConfigurationNotFoundException;
use SuperKernel\Mysql\Config\MysqlConfig;
use SuperKernel\Mysql\Config\MysqlOptionLoader;
use SuperKernel\MysqlMigration\Config\MigrationTargetResolver;
use SuperKernel\MysqlMigration\Config\MysqlMigrationConfig;
use SuperKernel\MysqlMigration\Config\MysqlMigrationOptionLoader;
use SuperKernel\MysqlMigration\Exception\InvalidMysqlMigrationConfigurationException;
use SuperKernel\MysqlMigration\Tests\Fixture\ConfigurationRegistry;
use SuperKernel\MysqlMigration\Tests\Fixture\MysqlItem;
use SuperKernel\MysqlMigration\Tests\Fixture\ProjectRoot;
use Throwable;

final class MigrationTargetResolverTest extends TestCase
{
    /** @throws Throwable When the item cannot be resolved */
    public function testTheDefaultItemResolvesAgainstTheProjectRoot(): void
    {
        $target = $this->resolver([
            'primary' => new MysqlMigrationConfig('migration'),
            'archive' => new MysqlMigrationConfig('migration', 'sql/archive'),
        ])->resolve(null);

        self::assertSame('/srv/app/migrations', $target->directory);
        self::assertSame('app', $target->schema);
        self::assertSame('migration', $target->config->connection);
        self::assertSame('app', $target->mysql->database);
    }

    /** @throws Throwable When the item cannot be resolved */
    public function testANamedItemAndAbsoluteDirectories(): void
    {
        $resolver = $this->resolver([
            'primary'  => new MysqlMigrationConfig('migration'),
            'archive'  => new MysqlMigrationConfig('migration', '/var/lib/sql'),
            'packaged' => new MysqlMigrationConfig('migration', 'phar:///opt/app.phar/sql'),
        ]);

        self::assertSame('/var/lib/sql', $resolver->resolve('archive')->directory);
        self::assertSame('phar:///opt/app.phar/sql', $resolver->resolve('packaged')->directory);
    }

    /** @throws Throwable When the item cannot be resolved */
    public function testWithoutAnItemTheCommandsAskForOne(): void
    {
        $this->expectException(ConfigurationNotFoundException::class);
        $this->expectExceptionMessageIs(
            'No MySQL migration item is declared; declare a MysqlMigrationConfig with #[Configuration].',
        );

        $this->resolver([])->resolve(null);
    }

    /** @throws Throwable When the item cannot be resolved */
    public function testAnUnknownNameIsReported(): void
    {
        $this->expectException(ConfigurationNotFoundException::class);
        $this->expectExceptionMessageIs('No MySQL migration item is named reporting.');

        $this->resolver([
            'primary' => new MysqlMigrationConfig('migration'),
        ])->resolve('reporting');
    }

    /** @throws Throwable When the item cannot be resolved */
    public function testAnItemOfAnotherClassIsRefused(): void
    {
        $this->expectException(InvalidMysqlMigrationConfigurationException::class);
        $this->expectExceptionMessageIs('The MySQL migration item must be a MysqlMigrationConfig.');

        $this->resolver([
            'primary' => new stdClass(),
        ])->resolve(null);
    }

    /** @throws Throwable When the item cannot be resolved */
    public function testTheItemIsValidated(): void
    {
        $this->expectException(InvalidMysqlMigrationConfigurationException::class);
        $this->expectExceptionMessageIs('The MySQL migration directory must be non-empty and contain no NUL bytes.');

        $this->resolver([
            'primary' => new MysqlMigrationConfig('migration', ''),
        ])->resolve(null);
    }

    /** @throws Throwable When the item cannot be resolved */
    public function testAnUndeclaredMysqlItemIsReported(): void
    {
        $this->expectException(InvalidMysqlMigrationConfigurationException::class);
        $this->expectExceptionMessageIs(
            'The MySQL migration item names the MySQL item primary, which is not declared.',
        );

        $this->resolver([
            'primary' => new MysqlMigrationConfig('primary'),
        ])->resolve(null);
    }

    /** @throws Throwable When the item cannot be resolved */
    public function testTheMysqlItemMustNameADatabase(): void
    {
        $this->expectException(InvalidMysqlMigrationConfigurationException::class);
        $this->expectExceptionMessageIs(
            'The MySQL item migration names no database, which MySQL migrations need for their history table.',
        );

        $this->resolver([
            'primary' => new MysqlMigrationConfig('migration'),
        ], null)->resolve(null);
    }

    /** @param array<string, object> $items The migration items by name */
    private function resolver(array $items, ?string $database = 'app'): MigrationTargetResolver
    {
        $registry = new ConfigurationRegistry([
            MysqlMigrationConfig::class => $items,
            MysqlConfig::class          => [
                'migration' => MysqlItem::create(database: $database),
            ],
        ]);

        return new MigrationTargetResolver(
            new MysqlMigrationOptionLoader($registry),
            new MysqlOptionLoader($registry),
            new ProjectRoot('/srv/app/'),
        );
    }
}
