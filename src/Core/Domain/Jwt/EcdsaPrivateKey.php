<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * An `ES256` private key: OpenSSL writes DER, where JWS carries R‖S.
 */
final readonly class EcdsaPrivateKey implements SignerInterface
{
    public function __construct(
        private OpenSslPrivateKey $key,
    ) {}

    public function sign(string $signingInput): string
    {
        return Der::ecdsaSignatureToRaw($this->key->sign($signingInput));
    }
}
