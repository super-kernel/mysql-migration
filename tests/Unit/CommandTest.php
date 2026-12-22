<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionException;
use SuperKernel\Command\Attribute\Command as AttributeCommand;
use SuperKernel\Config\Exception\ConfigurationNotFoundException;
use SuperKernel\Mysql\Config\MysqlOptionLoader;
use SuperKernel\Mysql\Factory\MysqlFactory;
use SuperKernel\Mysql\Pool\MysqlPool;
use SuperKernel\MysqlMigration\Command\MysqlMigrationRepairCommand;
use SuperKernel\MysqlMigration\Command\MysqlMigrationRunCommand;
use SuperKernel\MysqlMigration\Command\MysqlMigrationStatusCommand;
use SuperKernel\MysqlMigration\Config\MigrationTargetResolver;
use SuperKernel\MysqlMigration\Config\MysqlMigrationOptionLoader;
use SuperKernel\MysqlMigration\Console\CoroutineSession;
use SuperKernel\MysqlMigration\Tests\Fixture\ConfigurationRegistry;
use SuperKernel\MysqlMigration\Tests\Fixture\ProjectRoot;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Throwable;

final class CommandTest extends TestCase
{
    /** @return iterable<string, array{class-string<Command>, string, string}> */
    public static function commands(): iterable
    {
        yield 'run' => [
            MysqlMigrationRunCommand::class,
            'mysql:migration:run',
            'Applies the pending MySQL migrations.',
        ];
        yield 'status' => [
            MysqlMigrationStatusCommand::class,
            'mysql:migration:status',
            'Shows the state of the MySQL migrations.',
        ];
        yield 'repair' => [
            MysqlMigrationRepairCommand::class,
            'mysql:migration:repair',
            'Records whether an interrupted MySQL migration statement took effect.',
        ];
    }

    /**
     * @param class-string<Command> $class
     *
     * @throws ReflectionException When the command class does not exist
     */
    #[DataProvider('commands')]
    public function testEachCommandIsDeclaredForDiscovery(string $class, string $name, string $description): void
    {
        $attributes = new ReflectionClass($class)->getAttributes(AttributeCommand::class);

        self::assertCount(1, $attributes);
        $declaration = $attributes[0]->newInstance();
        self::assertSame($name, $declaration->name);
        self::assertSame($description, $declaration->description);
        self::assertSame([], $declaration->aliases);
        self::assertFalse($declaration->hidden);

        $command = new $class(...$this->dependencies());

        self::assertSame($name, $command->getName());
        self::assertSame($description, $command->getDescription());
        self::assertTrue($command->getDefinition()->hasArgument('name'));
        self::assertFalse($command->getDefinition()->getArgument('name')->isRequired());
    }

    public function testRepairTakesOneOutcome(): void
    {
        $definition = new MysqlMigrationRepairCommand(...$this->dependencies())->getDefinition();

        self::assertFalse($definition->getOption('applied')->acceptValue());
        self::assertFalse($definition->getOption('not-applied')->acceptValue());

        foreach ([
            [
                [],
                'Give --applied or --not-applied.',
            ],
            [
                [
                    '--applied'     => true,
                    '--not-applied' => true,
                ],
                'Give only one of --applied and --not-applied.',
            ],
        ] as [$input, $message]) {
            $tester = new CommandTester(new MysqlMigrationRepairCommand(...$this->dependencies()));

            self::assertSame(Command::FAILURE, $tester->execute($input, [
                'capture_stderr_separately' => true,
            ]));
            self::assertSame($message . "\n", $tester->getErrorOutput());
            self::assertSame('', $tester->getDisplay());
        }
    }

    /** @return iterable<string, array{class-string<Command>}> */
    public static function commandClasses(): iterable
    {
        foreach (self::commands() as $name => [$class]) {
            yield $name => [
                $class,
            ];
        }
    }

    /**
     * @param class-string<Command> $class
     *
     * @throws Throwable When the command fails other than expected
     */
    #[DataProvider('commandClasses')]
    public function testWithoutADeclaredItemACommandAsksForOne(string $class): void
    {
        $tester = new CommandTester(new $class(...$this->dependencies()));
        $input = MysqlMigrationRepairCommand::class === $class ? [
            '--applied' => true,
        ] : [];

        $this->expectException(ConfigurationNotFoundException::class);
        $this->expectExceptionMessageIs(
            'No MySQL migration item is declared; declare a MysqlMigrationConfig with #[Configuration].',
        );

        $tester->execute($input);
    }

    /** @return array{MigrationTargetResolver, CoroutineSession} */
    private function dependencies(): array
    {
        $registry = new ConfigurationRegistry();
        $mysql = new MysqlOptionLoader($registry);
        $pool = new MysqlPool();

        return [
            new MigrationTargetResolver(new MysqlMigrationOptionLoader($registry), $mysql, new ProjectRoot('/srv/app')),
            new CoroutineSession(new MysqlFactory($pool, $mysql), $pool),
        ];
    }
}
