<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * An `ES256` public key: JWS carries R‖S, where OpenSSL reads DER.
 */
final readonly class EcdsaPublicKey implements VerifierInterface
{
    public function __construct(
        private OpenSslPublicKey $key,
    ) {}

    public function verify(string $signingInput, string $signature): bool
    {
        $der = Der::rawToEcdsaSignature($signature);

        return $der !== null && $this->key->verify($signingInput, $der);
    }
}
