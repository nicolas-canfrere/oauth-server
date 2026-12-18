<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

interface VerifierInterface
{
    public function verify(string $signingInput, string $signature): bool;
}
