<?php

declare(strict_types=1);

namespace App\UserInterface\Cli;

use App\Core\Application\Keys\KeyRefusedException;
use App\Core\Application\Keys\RemoveKeyCommand;
use App\Core\Application\Keys\RemoveKeyHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Removes a server key at once, whatever its state, and writes `<kid> removed`. The command checks itself that the kid
 * is given: Symfony Console declares it optional, so that a missing one is refused with the reason `invalid_usage`.
 */
#[AsCommand(name: 'app:keys:remove', description: 'Removes a server key at once, whatever its state')]
final class RemoveKeyConsoleCommand extends Command
{
    // `UserInterface` does not reach `Core/Domain`: the only reason of its own is written here.
    private const string INVALID_USAGE = 'invalid_usage';

    public function __construct(
        private readonly RemoveKeyHandler $handler,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('kid', InputArgument::OPTIONAL, 'The kid of the key');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $kid = $input->getArgument('kid');
        if (!\is_string($kid) || $kid === '') {
            return self::refuse($output, self::INVALID_USAGE, 'The command needs the kid of the key.');
        }

        try {
            ($this->handler)(new RemoveKeyCommand($kid));
        } catch (KeyRefusedException $refusal) {
            return self::refuse($output, $refusal->reason, $refusal->getMessage());
        }

        $output->writeln($kid . ' removed', OutputInterface::OUTPUT_RAW);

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
