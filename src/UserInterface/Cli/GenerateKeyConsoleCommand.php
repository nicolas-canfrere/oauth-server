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
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Creates an announced server key, and writes `<kid> announced`. The command checks itself that the algorithm is
 * given: Symfony Console declares it optional, so that a missing one is refused with the reason `invalid_usage`.
 */
#[AsCommand(name: 'app:keys:generate', description: 'Creates an announced server key for an algorithm')]
final class GenerateKeyConsoleCommand extends Command
{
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
        $algorithm = ConsoleProtocol::filledArgument($input, 'algorithm');
        if ($algorithm === null) {
            return ConsoleProtocol::refuseUsage($output, 'The command needs the algorithm of the key.');
        }

        try {
            $kid = ($this->handler)(new GenerateKeyCommand($algorithm));
        } catch (KeyRefusedException $refusal) {
            return ConsoleProtocol::refuse($output, $refusal->reason, $refusal->getMessage());
        }

        $output->writeln($kid . ' announced', OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }
}
