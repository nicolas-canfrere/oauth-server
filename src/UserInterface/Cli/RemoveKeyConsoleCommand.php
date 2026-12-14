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
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Removes a server key at once, whatever its state, and writes `<kid> removed`. The command checks itself that the kid
 * is given: Symfony Console declares it optional, so that a missing one is refused with the reason `invalid_usage`.
 */
#[AsCommand(name: 'app:keys:remove', description: 'Removes a server key at once, whatever its state')]
final class RemoveKeyConsoleCommand extends Command
{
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
        $kid = ConsoleProtocol::filledArgument($input, 'kid');
        if ($kid === null) {
            return ConsoleProtocol::refuseUsage($output, 'The command needs the kid of the key.');
        }

        try {
            ($this->handler)(new RemoveKeyCommand($kid));
        } catch (KeyRefusedException $refusal) {
            return ConsoleProtocol::refuse($output, $refusal->reason, $refusal->getMessage());
        }

        $output->writeln($kid . ' removed', OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }
}
