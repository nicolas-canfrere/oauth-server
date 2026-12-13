<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * The private part of an asymmetric key, which signs as OpenSSL writes a signature.
 */
final readonly class OpenSslPrivateKey implements SignerInterface
{
    public function __construct(
        private \OpenSSLAsymmetricKey $key,
        private OpenSslPublicKey $publicKey,
    ) {}

    /**
     * The signature is verified with the public key before it is returned: OpenSSL signs with a private key that does
     * not match its public part. A failure of `openssl_sign` and a signature that does not verify are the same
     * refusal, the first one being unreachable alone.
     */
    public function sign(string $signingInput): string
    {
        openssl_sign($signingInput, $signature, $this->key, \OPENSSL_ALGO_SHA256);
        if (!\is_string($signature) || !$this->publicKey->verify($signingInput, $signature)) {
            throw new RefusalException(RefusalReason::InvalidKey, 'The key produces a signature that does not verify.');
        }

        return $signature;
    }
}
