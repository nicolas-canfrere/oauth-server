<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

interface SignerInterface
{
    /**
     * @return string the raw bytes of the signature, as JWS carries them
     */
    public function sign(string $signingInput): string;
}
