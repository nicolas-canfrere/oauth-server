<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

interface SignerInterface
{
    public function sign(string $signingInput): string;
}
