<?php

declare(strict_types=1);

namespace App\UserInterface\Cli;

use App\Core\Application\Clients\ClientRefusedException;
use App\Core\Application\Clients\EnableClientCommand;
use App\Core\Application\Clients\EnableClientHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:clients:enable', description: 'Re-enables a disabled client')]
final class EnableClientConsoleCommand extends Command
{
    public function __construct(
        private readonly EnableClientHandler $handler,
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
            ($this->handler)(new EnableClientCommand($clientId));
        } catch (ClientRefusedException $refusal) {
            return ConsoleProtocol::refuse($output, $refusal->reason, $refusal->getMessage());
        }

        $output->writeln($clientId . ' active', OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }
}
