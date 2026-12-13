<?php

declare(strict_types=1);

namespace App\Core\Application\Jwt;

use App\Core\Domain\Jwt\Expectations;
use App\Core\Domain\Jwt\Jwt;
use App\Core\Domain\Jwt\Key;
use App\Core\Domain\Jwt\RefusalException;
use Psr\Clock\ClockInterface;

/**
 * Verifies a JWT with the key and the expectations of the query, at the current instant of the clock (CON-03,
 * DEC-13). A refusal of the domain becomes a `JwtRefusedException` with the same reason and the same message: the
 * handler never lets a type of `Core/Domain` out.
 */
final readonly class VerifyJwtHandler
{
    public function __construct(private ClockInterface $clock) {}

    public function __invoke(VerifyJwtQuery $query): VerifiedJwt
    {
        try {
            $key = Key::fromJwk($query->jwk, $query->algorithm);
            $expectations = new Expectations($query->type, $query->issuer, $query->audience, $query->expirationRequired, $query->leeway);
            $jwt = Jwt::verify($query->token, $key, $expectations, $this->clock->now()->getTimestamp());
        } catch (RefusalException $refusal) {
            throw new JwtRefusedException($refusal->reason->value, $refusal->getMessage());
        }

        return new VerifiedJwt($jwt->headerJson, $jwt->claimsJson, $jwt->header, $jwt->claims);
    }
}
