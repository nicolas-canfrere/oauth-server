<?php

declare(strict_types=1);

namespace App\Core\Application\Jwt;

final readonly class VerifyJwtQuery
{
    public const int DEFAULT_LEEWAY = 30;

    public function __construct(
        public string $token,
        public string $jwk,
        public ?string $algorithm,
        public string $type,
        public ?string $issuer,
        public ?string $audience,
        public bool $expirationRequired = true,
        public int $leeway = self::DEFAULT_LEEWAY,
    ) {}
}
