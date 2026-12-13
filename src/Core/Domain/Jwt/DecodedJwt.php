<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * A JWT that passed every check of the verification: the decoded header and claims, as received.
 */
final readonly class DecodedJwt
{
    /**
     * @param array<int|string, mixed> $header the header decoded in array mode
     * @param array<int|string, mixed> $claims the claims decoded in array mode
     */
    public function __construct(
        public string $headerJson,
        public string $claimsJson,
        public array $header,
        public array $claims,
    ) {}
}
