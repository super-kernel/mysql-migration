<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Integration;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionException;
use SuperKernel;
use SuperKernel\Annotator\AnnotationCollector;
use SuperKernel\Annotator\Model\AttributeMetadata;
use SuperKernel\Annotator\Model\PackageAnnotations;
use SuperKernel\Config\Exception\ConfigurationNotFoundException;
use SuperKernel\Context\ApplicationContext;
use SuperKernel\Di\Container;
use SuperKernel\MysqlMigration\Command\MysqlMigrationRunCommand;
use SuperKernel\MysqlMigration\Config\MigrationTargetResolver;
use SuperKernel\MysqlMigration\Tests\Fixture\Discovery\MysqlItems;
use SuperKernel\MysqlMigration\Tests\Fixture\Discovery\SeveralMigrationItems;
use SuperKernel\MysqlMigration\Tests\Fixture\Discovery\SingleMigrationItem;
use Symfony\Component\Console\CommandLoader\CommandLoaderInterface;
use Throwable;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CommandDiscoveryTest extends TestCase
{
    /** @throws Throwable When the container graph fails */
    public function testTheCommandsAreRegisteredWithoutLoadingItems(): void
    {
        $container = $this->container(SingleMigrationItem::class);
        $migrations = $container->get(SingleMigrationItem::class);
        self::assertInstanceOf(SingleMigrationItem::class, $migrations);
        $mysql = $container->get(MysqlItems::class);
        self::assertInstanceOf(MysqlItems::class, $mysql);
        $loader = $container->get(CommandLoaderInterface::class);
        self::assertInstanceOf(CommandLoaderInterface::class, $loader);

        foreach ([
            'mysql:migration:run'    => 'Applies the pending MySQL migrations.',
            'mysql:migration:status' => 'Shows the state of the MySQL migrations.',
            'mysql:migration:repair' => 'Records whether an interrupted MySQL migration statement took effect.',
        ] as $name => $description) {
            self::assertTrue($loader->has($name));
            self::assertContains($name, $loader->getNames());
            self::assertSame($description, $loader->get($name)->getDescription());
        }

        self::assertInstanceOf(MysqlMigrationRunCommand::class, $container->get(MysqlMigrationRunCommand::class));
        self::assertSame(0, $migrations->calls);
        self::assertSame(0, $mysql->calls);
    }

    /** @throws Throwable When the container graph fails */
    public function testTheSoleItemIsTheDefault(): void
    {
        $container = $this->container(SingleMigrationItem::class);
        $resolver = $container->get(MigrationTargetResolver::class);
        self::assertInstanceOf(MigrationTargetResolver::class, $resolver);

        $target = $resolver->resolve(null);

        self::assertSame('/srv/app/migrations', $target->directory);
        self::assertSame('app', $target->schema);
        self::assertSame($target->config, $resolver->resolve('primary')->config);
    }

    /** @throws Throwable When the container graph fails */
    public function testSeveralItemsWithoutADefaultNeedAName(): void
    {
        $container = $this->container(SeveralMigrationItems::class);
        $resolver = $container->get(MigrationTargetResolver::class);
        self::assertInstanceOf(MigrationTargetResolver::class, $resolver);

        self::assertSame('/srv/app/sql/archive', $resolver->resolve('archive')->directory);

        $this->expectException(ConfigurationNotFoundException::class);
        $this->expectExceptionMessageIs(
            'Configuration contract SuperKernel\\MysqlMigration\\Config\\MysqlMigrationConfig has multiple items but no'
            . ' default item is declared.',
        );

        $resolver->resolve(null);
    }

    /** @throws Throwable When the container graph fails */
    public function testWithoutADeclarationTheCommandsAskForOne(): void
    {
        $resolver = $this->container()->get(MigrationTargetResolver::class);
        self::assertInstanceOf(MigrationTargetResolver::class, $resolver);

        $this->expectException(ConfigurationNotFoundException::class);
        $this->expectExceptionMessageIs(
            'No MySQL migration item is declared; declare a MysqlMigrationConfig with #[Configuration].',
        );

        $resolver->resolve(null);
    }

    /**
     * @param class-string|null $migrations The class that declares the migration items, if any
     *
     * @throws ReflectionException When a production or fixture declaration cannot be reflected
     */
    private function container(?string $migrations = null): Container
    {
        $classes = [
            SuperKernel\Di\Definer\ProviderDefiner::class,
            SuperKernel\Di\Definer\FactoryDefiner::class,
            SuperKernel\Di\Definer\ClassDefiner::class,
            SuperKernel\Di\Resolver\FactoryResolver::class,
            SuperKernel\Di\Resolver\ProviderResolver::class,
            SuperKernel\Di\Resolver\ClassResolver::class,
            SuperKernel\Di\Resolver\PropertyResolver::class,
            SuperKernel\Di\Resolver\MethodResolver::class,
            SuperKernel\Di\PropertyHandler\AutowiredPropertyHandler::class,
            SuperKernel\Reflector\Provider\ReflectorProvider::class,
            SuperKernel\Config\Provider\ConfigProvider::class,
            SuperKernel\Command\Provider\CommandLoaderProvider::class,
            SuperKernel\Mysql\Factory\MysqlFactory::class,
            SuperKernel\Mysql\Pool\MysqlPool::class,
            SuperKernel\MysqlMigration\Command\MysqlMigrationRunCommand::class,
            SuperKernel\MysqlMigration\Command\MysqlMigrationStatusCommand::class,
            SuperKernel\MysqlMigration\Command\MysqlMigrationRepairCommand::class,
            SuperKernel\MysqlMigration\Tests\Fixture\Discovery\ApplicationRoot::class,
            SuperKernel\MysqlMigration\Tests\Fixture\Discovery\MysqlItems::class,
        ];

        if (null !== $migrations) {
            $classes[] = $migrations;
        }

        $metadata = [];

        foreach ($classes as $class) {
            foreach (new ReflectionClass($class)->getAttributes() as $attribute) {
                $metadata[$class][] = new AttributeMetadata($attribute->newInstance());
            }
        }

        $container = new Container(new AnnotationCollector([
            new PackageAnnotations('super-kernel/mysql-migration-test', null, $metadata, [], []),
        ]));
        ApplicationContext::setContainer($container);

        return $container;
    }
}
