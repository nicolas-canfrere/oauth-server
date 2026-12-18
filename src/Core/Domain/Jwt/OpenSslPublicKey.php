<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

final readonly class OpenSslPublicKey implements VerifierInterface
{
    public function __construct(
        private \OpenSSLAsymmetricKey $key,
    ) {}

    public function verify(string $signingInput, string $signature): bool
    {
        return openssl_verify($signingInput, $signature, $this->key, \OPENSSL_ALGO_SHA256) === 1;
    }
}
