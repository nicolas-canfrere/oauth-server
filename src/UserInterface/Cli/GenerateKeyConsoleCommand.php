<?php

declare(strict_types=1);

namespace App\UserInterface\Cli;

use App\Core\Application\Keys\GenerateKeyCommand;
use App\Core\Application\Keys\GenerateKeyHandler;
use App\Core\Application\Keys\KeyRefusedException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Creates an announced server key, and writes `<kid> announced`. The command checks itself that the algorithm is
 * given: Symfony Console declares it optional, so that a missing one is refused with the reason `invalid_usage`.
 */
#[AsCommand(name: 'app:keys:generate', description: 'Creates an announced server key for an algorithm')]
final class GenerateKeyConsoleCommand extends Command
{
    // `UserInterface` does not reach `Core/Domain`: the only reason of its own is written here.
    private const string INVALID_USAGE = 'invalid_usage';

    public function __construct(
        private readonly GenerateKeyHandler $handler,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('algorithm', InputArgument::OPTIONAL, 'RS256 or ES256');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $algorithm = $input->getArgument('algorithm');
        if (!\is_string($algorithm) || $algorithm === '') {
            return self::refuse($output, self::INVALID_USAGE, 'The command needs the algorithm of the key.');
        }

        try {
            $kid = ($this->handler)(new GenerateKeyCommand($algorithm));
        } catch (KeyRefusedException $refusal) {
            return self::refuse($output, $refusal->reason, $refusal->getMessage());
        }

        $output->writeln($kid . ' announced', OutputInterface::OUTPUT_RAW);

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
