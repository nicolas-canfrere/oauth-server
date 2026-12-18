<?php

declare(strict_types=1);

namespace App\Core\Application\Clients;

final readonly class IdentifiedClient
{
    public function __construct(
        public string $clientId,
        public bool $authenticated,
    ) {}
}
