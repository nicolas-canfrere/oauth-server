<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

final readonly class DecodedJws
{
    /**
     * @param array<int|string, mixed> $header
     */
    public function __construct(
        public string $headerJson,
        public string $payload,
        public array $header,
    ) {}
}
