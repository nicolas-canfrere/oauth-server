<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * The secret of an `oct` key: whoever holds it both signs and verifies.
 */
final readonly class HmacSecret implements SignerInterface, VerifierInterface
{
    public function __construct(
        private string $secret,
    ) {}

    public function sign(string $signingInput): string
    {
        return hash_hmac('sha256', $signingInput, $this->secret, true);
    }

    public function verify(string $signingInput, string $signature): bool
    {
        // Constant-time comparison (RFC 7518, section 3.2): never `===`.
        return hash_equals($this->sign($signingInput), $signature);
    }
}
