<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Command;

use SuperKernel\Command\Attribute\Command as AttributeCommand;
use SuperKernel\Mysql\Database;
use SuperKernel\MysqlMigration\Config\MigrationTargetResolver;
use SuperKernel\MysqlMigration\Console\CoroutineSession;
use SuperKernel\MysqlMigration\Console\ErrorOutput;
use SuperKernel\MysqlMigration\File\MigrationDirectory;
use SuperKernel\MysqlMigration\Runner\MigrationRun;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

use function is_string;

#[AttributeCommand(
    name: self::NAME,
    description: self::DESCRIPTION,
)]
/** @internal The command mysql:migration:run; run it by that name. */
final class MysqlMigrationRunCommand extends Command
{
    private const string NAME = 'mysql:migration:run';
    private const string DESCRIPTION = 'Applies the pending MySQL migrations.';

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
    }

    /**
     * @throws Throwable When the configuration, the directory, or MySQL fails outside the statements of the migrations;
     *                   Console renders the failure
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $name = $input->getArgument('name');
        $target = $this->targets->resolve(is_string($name) ? $name : null);
        $files = MigrationDirectory::read($target->directory);
        $errors = ErrorOutput::of($output);

        return $this->session->run(
            $target->config->connection,
            static fn(Database $database): int => MigrationRun::execute(
                $database,
                $target,
                $files,
                $output,
                $errors,
            ),
        );
    }
}
