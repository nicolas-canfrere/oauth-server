<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

final readonly class DecodedJwt
{
    /**
     * @param array<int|string, mixed> $header
     * @param array<int|string, mixed> $claims
     */
    public function __construct(
        public string $headerJson,
        public string $claimsJson,
        public array $header,
        public array $claims,
    ) {}
}
