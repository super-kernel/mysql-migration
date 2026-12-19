<?php

declare(strict_types=1);

namespace SuperKernel\MysqlMigration\Console;

use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Selects the output for problems and failures: the error stream of a console, or the output itself.
 *
 * @internal
 */
final class ErrorOutput
{
    public static function of(OutputInterface $output): OutputInterface
    {
        return $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
    }
}
