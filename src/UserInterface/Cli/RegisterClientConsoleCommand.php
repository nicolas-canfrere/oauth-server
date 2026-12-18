<?php

declare(strict_types=1);

namespace App\UserInterface\Cli;

use App\Core\Application\Clients\ClientRefusedException;
use App\Core\Application\Clients\RegisterClientCommand;
use App\Core\Application\Clients\RegisterClientHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:clients:register', description: 'Registers a confidential or public client')]
final class RegisterClientConsoleCommand extends Command
{
    public function __construct(
        private readonly RegisterClientHandler $handler,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('method', InputArgument::OPTIONAL, 'client_secret or none')
            ->addArgument('name', InputArgument::OPTIONAL, 'The name of the client');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $method = ConsoleProtocol::filledArgument($input, 'method');
        $name = ConsoleProtocol::filledArgument($input, 'name');
        if ($method === null || $name === null) {
            return ConsoleProtocol::refuseUsage($output, 'The command needs the authentication method and the name of the client.');
        }

        try {
            $client = ($this->handler)(new RegisterClientCommand($method, $name));
        } catch (ClientRefusedException $refusal) {
            return ConsoleProtocol::refuse($output, $refusal->reason, $refusal->getMessage());
        }

        $output->writeln('client_id ' . $client->clientId, OutputInterface::OUTPUT_RAW);
        if ($client->secret !== null) {
            $output->writeln('client_secret ' . $client->secret, OutputInterface::OUTPUT_RAW);
        }

        return Command::SUCCESS;
    }
}
