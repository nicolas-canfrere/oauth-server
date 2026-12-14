<?php

declare(strict_types=1);

namespace App\UserInterface\Cli;

use App\Core\Application\Keys\ActivateKeyCommand;
use App\Core\Application\Keys\ActivateKeyHandler;
use App\Core\Application\Keys\KeyRefusedException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Activates an announced server key, and writes `<kid> active`, then `<kid> retired` for the key that it retired. The
 * command checks itself that the kid is given: Symfony Console declares it optional, so that a missing one is refused
 * with the reason `invalid_usage`.
 */
#[AsCommand(name: 'app:keys:activate', description: 'Activates an announced server key and retires the active key of its algorithm')]
final class ActivateKeyConsoleCommand extends Command
{
    public function __construct(
        private readonly ActivateKeyHandler $handler,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('force', null, InputOption::VALUE_NONE, 'Activates the key before the end of the announcement delay')
            ->addArgument('kid', InputArgument::OPTIONAL, 'The kid of the key');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $kid = ConsoleProtocol::filledArgument($input, 'kid');
        if ($kid === null) {
            return ConsoleProtocol::refuseUsage($output, 'The command needs the kid of the key.');
        }

        try {
            $retired = ($this->handler)(new ActivateKeyCommand($kid, $input->getOption('force') === true));
        } catch (KeyRefusedException $refusal) {
            return ConsoleProtocol::refuse($output, $refusal->reason, $refusal->getMessage());
        }

        $output->writeln($kid . ' active', OutputInterface::OUTPUT_RAW);
        if ($retired !== null) {
            $output->writeln($retired . ' retired', OutputInterface::OUTPUT_RAW);
        }

        return Command::SUCCESS;
    }
}
