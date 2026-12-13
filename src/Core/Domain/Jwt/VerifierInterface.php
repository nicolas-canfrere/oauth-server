<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

interface VerifierInterface
{
    /**
     * @param string $signature the raw bytes of the signature, as JWS carries them
     */
    public function verify(string $signingInput, string $signature): bool;
}
