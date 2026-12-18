<?php

declare(strict_types=1);

namespace App\Core\Application\Clients;

final readonly class ChangeClientSecretCommand
{
    public function __construct(
        public string $clientId,
    ) {}
}
