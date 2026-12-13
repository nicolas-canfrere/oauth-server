<?php

declare(strict_types=1);

namespace App\Core\Application\Jwt;

/**
 * A verified JWT (CON-03): the decoded header and claims, as text and in array mode.
 */
final readonly class VerifiedJwt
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
