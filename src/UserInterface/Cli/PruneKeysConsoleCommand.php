<?php

declare(strict_types=1);

namespace App\UserInterface\Cli;

use App\Core\Application\Keys\KeyRefusedException;
use App\Core\Application\Keys\PruneKeysCommand;
use App\Core\Application\Keys\PruneKeysHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Removes every retired server key whose retention delay has elapsed, and writes `<kid> removed` for each of them.
 */
#[AsCommand(name: 'app:keys:prune', description: 'Removes the retired server keys whose retention delay has elapsed')]
final class PruneKeysConsoleCommand extends Command
{
    public function __construct(
        private readonly PruneKeysHandler $handler,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $pruned = ($this->handler)(new PruneKeysCommand());
        } catch (KeyRefusedException $refusal) {
            return self::refuse($output, $refusal->reason, $refusal->getMessage());
        }

        foreach ($pruned as $kid) {
            $output->writeln($kid . ' removed', OutputInterface::OUTPUT_RAW);
        }

        return Command::SUCCESS;
    }

    /**
     * Writes the reason and the message of a refusal on the error output, and nothing on the standard output.
     */
    private static function refuse(OutputInterface $output, string $reason, string $message): int
    {
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $errorOutput->writeln($reason . ': ' . $message, OutputInterface::OUTPUT_RAW);

        return Command::FAILURE;
    }
}
