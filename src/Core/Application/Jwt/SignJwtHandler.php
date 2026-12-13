<?php

declare(strict_types=1);

namespace App\Core\Application\Jwt;

use App\Core\Domain\Jwt\Jwt;
use App\Core\Domain\Jwt\Key;
use App\Core\Domain\Jwt\RefusalException;

/**
 * Signs a JWT with the key of the command (CON-03). A refusal of the domain becomes a `JwtRefusedException` with the
 * same reason and the same message: the handler never lets a type of `Core/Domain` out.
 */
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
