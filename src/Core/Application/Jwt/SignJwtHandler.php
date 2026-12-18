<?php

declare(strict_types=1);

namespace App\Core\Application\Jwt;

use App\Core\Domain\Jwt\Jwt;
use App\Core\Domain\Jwt\Key;
use App\Core\Domain\Jwt\RefusalException;

final readonly class SignJwtHandler
{
    public function __invoke(SignJwtCommand $command): string
    {
        try {
            return Jwt::sign($command->type, $command->claims, Key::fromJwk($command->jwk, $command->algorithm));
        } catch (RefusalException $refusal) {
            throw new JwtRefusedException($refusal->reason->value, $refusal->getMessage());
        }
    }
}
