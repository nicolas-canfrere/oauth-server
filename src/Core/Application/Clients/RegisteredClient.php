<?php

declare(strict_types=1);

namespace App\Core\Application\Clients;

final readonly class RegisteredClient
{
    public function __construct(
        public string $clientId,
        #[\SensitiveParameter] public ?string $secret,
    ) {}
}
