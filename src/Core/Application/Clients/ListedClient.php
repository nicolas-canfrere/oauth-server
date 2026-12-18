<?php

declare(strict_types=1);

namespace App\Core\Application\Clients;

final readonly class ListedClient
{
    public function __construct(
        public string $clientId,
        public string $name,
        public string $authenticationMethod,
        public string $state,
        public int $createdAt,
    ) {}
}
