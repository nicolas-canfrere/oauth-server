<?php

declare(strict_types=1);

namespace App\Core\Domain\Clients;

interface ClientStoreInterface
{
    public function add(Client $client): void;

    public function find(string $clientId): ?Client;

    /**
     * @return list<Client>
     */
    public function all(): array;

    public function replaceSecretHash(string $clientId, string $secretHash): ClientChange;

    public function disable(string $clientId, int $now): ClientChange;

    public function enable(string $clientId): ClientChange;
}
