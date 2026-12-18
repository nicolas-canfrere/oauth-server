<?php

declare(strict_types=1);

namespace App\UserInterface\Cli;

use App\Core\Application\Clients\ChangeClientSecretCommand;
use App\Core\Application\Clients\ChangeClientSecretHandler;
use App\Core\Application\Clients\ClientRefusedException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:clients:change-secret', description: 'Replaces the secret of a confidential client')]
final class ChangeClientSecretConsoleCommand extends Command
{
    public function __construct(
        private readonly ChangeClientSecretHandler $handler,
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
            $secret = ($this->handler)(new ChangeClientSecretCommand($clientId));
        } catch (ClientRefusedException $refusal) {
            return ConsoleProtocol::refuse($output, $refusal->reason, $refusal->getMessage());
        }

        $output->writeln('client_id ' . $clientId, OutputInterface::OUTPUT_RAW);
        $output->writeln('client_secret ' . $secret, OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }
}
