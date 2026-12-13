<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * A JWS whose signature was verified (INV-27): the decoded header and payload, as received.
 */
final readonly class DecodedJws
{
    /**
     * @param array<int|string, mixed> $header the header decoded in array mode
     */
    public function __construct(
        public string $headerJson,
        public string $payload,
        public array $header,
    ) {}
}
