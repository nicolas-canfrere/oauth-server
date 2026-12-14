<?php

declare(strict_types=1);

namespace App\UserInterface\Cli;

use App\Core\Application\Keys\KeyRefusedException;
use App\Core\Application\Keys\ListKeysHandler;
use App\Core\Application\Keys\ListKeysQuery;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Writes one line per server key, `<kid> <algorithm> <state> <next instant>`, where the next instant is written in UTC
 * to the second, or `-` for the active key, which waits for no instant.
 */
#[AsCommand(name: 'app:keys:list', description: 'Lists the server keys with their state and their next permitted instant')]
final class ListKeysConsoleCommand extends Command
{
    public function __construct(
        private readonly ListKeysHandler $handler,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $keys = ($this->handler)(new ListKeysQuery());
        } catch (KeyRefusedException $refusal) {
            return self::refuse($output, $refusal->reason, $refusal->getMessage());
        }

        foreach ($keys as $key) {
            $output->writeln(
                \sprintf(
                    '%s %s %s %s',
                    $key->kid,
                    $key->algorithm,
                    $key->state,
                    $key->nextTransitionAt === null ? '-' : gmdate('Y-m-d\TH:i:s\Z', $key->nextTransitionAt),
                ),
                OutputInterface::OUTPUT_RAW,
            );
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
