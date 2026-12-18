<?php

declare(strict_types=1);

namespace App\Core\Application\Clients;

final readonly class EnableClientCommand
{
    public function __construct(
        public string $clientId,
    ) {}
}
