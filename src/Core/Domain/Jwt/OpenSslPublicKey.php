<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * The public part of an asymmetric key, which verifies a signature as OpenSSL writes it.
 */
final readonly class OpenSslPublicKey implements VerifierInterface
{
    public function __construct(
        private \OpenSSLAsymmetricKey $key,
    ) {}

    /**
     * Any other result of `openssl_verify` than 1, an error included, is a mismatch.
     */
    public function verify(string $signingInput, string $signature): bool
    {
        return openssl_verify($signingInput, $signature, $this->key, \OPENSSL_ALGO_SHA256) === 1;
    }
}
