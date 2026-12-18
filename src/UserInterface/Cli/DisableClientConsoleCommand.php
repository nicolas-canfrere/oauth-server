<?php

declare(strict_types=1);

namespace App\UserInterface\Cli;

use App\Core\Application\Clients\ClientRefusedException;
use App\Core\Application\Clients\DisableClientCommand;
use App\Core\Application\Clients\DisableClientHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:clients:disable', description: 'Disables a client')]
final class DisableClientConsoleCommand extends Command
{
    public function __construct(
        private readonly DisableClientHandler $handler,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('client_id', InputArgument::OPTIONAL, 'The client_id of the client');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $clientId = ConsoleProtocol::filledArgument($input, 'client_id');
        if ($clientId === null) {
            return ConsoleProtocol::refuseUsage($output, 'The command needs the client_id of the client.');
        }

        try {
            ($this->handler)(new DisableClientCommand($clientId));
        } catch (ClientRefusedException $refusal) {
            return ConsoleProtocol::refuse($output, $refusal->reason, $refusal->getMessage());
        }

        $output->writeln($clientId . ' disabled', OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }
}
