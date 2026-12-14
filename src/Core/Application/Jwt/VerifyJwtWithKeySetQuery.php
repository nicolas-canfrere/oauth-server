<?php

declare(strict_types=1);

namespace App\Core\Application\Jwt;

final readonly class VerifyJwtWithKeySetQuery
{
    public function __construct(
        public string $token,
        public string $jwkSet,
        public string $type,
        public ?string $issuer,
        public ?string $audience,
        public bool $expirationRequired = true,
        public int $leeway = VerifyJwtQuery::DEFAULT_LEEWAY,
    ) {}
}
