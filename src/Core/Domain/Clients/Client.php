<?php

declare(strict_types=1);

namespace App\Core\Domain\Clients;

final readonly class Client
{
    public function __construct(
        public string $clientId,
        public string $name,
        public AuthenticationMethod $authenticationMethod,
        public ?string $secretHash,
        public int $createdAt,
        public ?int $disabledAt,
    ) {}
}
