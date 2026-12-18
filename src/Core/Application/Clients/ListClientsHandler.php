<?php

declare(strict_types=1);

namespace App\Core\Application\Clients;

use App\Core\Domain\Clients\Client;
use App\Core\Domain\Clients\ClientStoreInterface;

final readonly class ListClientsHandler
{
    public function __construct(
        private ClientStoreInterface $clients,
    ) {}

    /**
     * @return list<ListedClient>
     */
    public function __invoke(ListClientsQuery $query): array
    {
        return array_map(
            static fn(Client $client): ListedClient => new ListedClient(
                $client->clientId,
                $client->name,
                $client->authenticationMethod->value,
                $client->state()->value,
                $client->createdAt,
            ),
            $this->clients->all(),
        );
    }
}
