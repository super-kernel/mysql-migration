<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Command;

use SuperKernel\Command\Attribute\Command as AttributeCommand;
use SuperKernel\Mysql\Database;
use SuperKernel\MysqlMigration\Config\MigrationTargetResolver;
use SuperKernel\MysqlMigration\Console\CoroutineSession;
use SuperKernel\MysqlMigration\Console\ErrorOutput;
use SuperKernel\MysqlMigration\File\MigrationDirectory;
use SuperKernel\MysqlMigration\Runner\RepairRun;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

use function is_string;

#[AttributeCommand(
    name: self::NAME,
    description: self::DESCRIPTION,
)]
/** @internal The command mysql:migration:repair; run it by that name. */
final class MysqlMigrationRepairCommand extends Command
{
    private const string NAME = 'mysql:migration:repair';
    private const string DESCRIPTION = 'Records whether an interrupted MySQL migration statement took effect.';

    public function __construct(
        private readonly MigrationTargetResolver $targets,
        private readonly CoroutineSession        $session,
    )
    {
        parent::__construct(self::NAME);
        $this->setDescription(self::DESCRIPTION);
    }

    protected function configure(): void
    {
        $this->addArgument(
            'name',
            InputArgument::OPTIONAL,
            'The MysqlMigrationConfig item; the default item when omitted',
        );
        $this->addOption('applied', null, InputOption::VALUE_NONE, 'The statement took effect');
        $this->addOption('not-applied', null, InputOption::VALUE_NONE, 'The statement did not take effect');
    }

    /** @throws Throwable When the configuration, the directory, or MySQL fails; Console renders the failure */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $applied = true === $input->getOption('applied');

        if ($applied === (true === $input->getOption('not-applied'))) {
            ErrorOutput::of($output)->writeln(
                $applied ? 'Give only one of --applied and --not-applied.' : 'Give --applied or --not-applied.',
            );

            return self::FAILURE;
        }

        $name = $input->getArgument('name');
        $target = $this->targets->resolve(is_string($name) ? $name : null);
        $files = MigrationDirectory::read($target->directory);
        $errors = ErrorOutput::of($output);

        return $this->session->run(
            $target->config->connection,
            static fn(Database $database): int => RepairRun::execute(
                $database,
                $target,
                $files,
                $applied,
                $output,
                $errors,
            ),
        );
    }
}
