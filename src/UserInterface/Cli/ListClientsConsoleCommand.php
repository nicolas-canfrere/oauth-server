<?php

declare(strict_types=1);

namespace App\UserInterface\Cli;

use App\Core\Application\Clients\ListClientsHandler;
use App\Core\Application\Clients\ListClientsQuery;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:clients:list', description: 'Lists the registered clients with their authentication method and their state')]
final class ListClientsConsoleCommand extends Command
{
    public function __construct(
        private readonly ListClientsHandler $handler,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        foreach (($this->handler)(new ListClientsQuery()) as $client) {
            $output->writeln(
                \sprintf(
                    '%s %s %s %s %s',
                    $client->clientId,
                    $client->authenticationMethod,
                    $client->state,
                    gmdate('Y-m-d\TH:i:s\Z', $client->createdAt),
                    $client->name,
                ),
                OutputInterface::OUTPUT_RAW,
            );
        }

        return Command::SUCCESS;
    }
}
