<?php

declare(strict_types=1);

namespace App\Tests\TestDoubles\Core\Domain\Clients;

use App\Core\Domain\Clients\Client;
use App\Core\Domain\Clients\ClientId;
use App\Core\Domain\Clients\ClientStoreInterface;

/**
 * Keeps the clients in memory, by client id. Counting them lets a test check that nothing was stored.
 */
final class InMemoryClientStore implements ClientStoreInterface, \Countable
{
    /** @var array<string, Client> */
    private array $clients = [];

    #[\Override]
    public function add(Client $client): void
    {
        $this->clients[$client->clientId] = $client;
    }

    #[\Override]
    public function find(string $clientId): ?Client
    {
        return ClientId::isWellFormed($clientId) ? $this->clients[$clientId] ?? null : null;
    }

    #[\Override]
    public function count(): int
    {
        return \count($this->clients);
    }
}
