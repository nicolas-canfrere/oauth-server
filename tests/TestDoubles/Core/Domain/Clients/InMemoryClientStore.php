<?php

declare(strict_types=1);

namespace App\Tests\TestDoubles\Core\Domain\Clients;

use App\Core\Domain\Clients\Client;
use App\Core\Domain\Clients\ClientChange;
use App\Core\Domain\Clients\ClientId;
use App\Core\Domain\Clients\ClientState;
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
    public function all(): array
    {
        $clients = array_values($this->clients);
        usort(
            $clients,
            static fn(Client $a, Client $b): int => $a->createdAt <=> $b->createdAt ?: strcmp($a->clientId, $b->clientId),
        );

        return $clients;
    }

    #[\Override]
    public function replaceSecretHash(string $clientId, string $secretHash): ClientChange
    {
        return $this->change(
            $clientId,
            static fn(Client $client): bool => $client->secretHash !== null,
            static fn(Client $client): Client => $client->withSecretHash($secretHash),
        );
    }

    #[\Override]
    public function disable(string $clientId, int $now): ClientChange
    {
        return $this->change(
            $clientId,
            static fn(Client $client): bool => $client->state() === ClientState::Active,
            static fn(Client $client): Client => $client->disable($now),
        );
    }

    #[\Override]
    public function enable(string $clientId): ClientChange
    {
        return $this->change(
            $clientId,
            static fn(Client $client): bool => $client->state() === ClientState::Disabled,
            static fn(Client $client): Client => $client->enable(),
        );
    }

    #[\Override]
    public function count(): int
    {
        return \count($this->clients);
    }

    /**
     * @param \Closure(Client): bool $applies
     * @param \Closure(Client): Client $change
     */
    private function change(string $clientId, \Closure $applies, \Closure $change): ClientChange
    {
        $client = $this->find($clientId);
        if ($client === null) {
            return ClientChange::ClientNotFound;
        }
        if (!$applies($client)) {
            return ClientChange::NotApplicable;
        }

        $this->add($change($client));

        return ClientChange::Applied;
    }
}
