<?php

declare(strict_types=1);

namespace App\Core\Application\Jwt;

final readonly class SignJwtWithServerKeyCommand
{
    public function __construct(
        public string $algorithm,
        public string $type,
        public string $claims,
    ) {}
}
