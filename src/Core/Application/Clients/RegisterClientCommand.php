<?php

declare(strict_types=1);

namespace App\Core\Application\Clients;

final readonly class RegisterClientCommand
{
    public function __construct(
        public string $authenticationMethod,
        public string $name,
    ) {}
}
