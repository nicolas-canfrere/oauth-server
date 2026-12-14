<?php

declare(strict_types=1);

namespace App\Core\Application\Jwt;

use App\Core\Domain\Jwt\Expectations;
use App\Core\Domain\Jwt\JwkSet;
use App\Core\Domain\Jwt\Jwt;
use App\Core\Domain\Jwt\RefusalException;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Verifies a JWT with the key that its `kid` designates in the JWK Set of the query, with the expectations of the
 * query, at the current instant of the clock. The JWK Set is read before the expectations are checked. A refusal of
 * the domain becomes a `JwtRefusedException` with the same reason and the same message: the handler never lets a type
 * of `Core/Domain` out.
 *
 * Each refusal is a security event, logged once on the logger it receives, with its reason only: neither the token,
 * the key set nor a claim reaches the log.
 */
final readonly class VerifyJwtWithKeySetHandler
{
    public function __construct(
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(VerifyJwtWithKeySetQuery $query): VerifiedJwt
    {
        try {
            $keys = JwkSet::fromJson($query->jwkSet);
            $expectations = new Expectations($query->type, $query->issuer, $query->audience, $query->expirationRequired, $query->leeway);
            $jwt = Jwt::verifyWithKeySet($query->token, $keys, $expectations, $this->clock->now()->getTimestamp());
        } catch (RefusalException $refusal) {
            $this->logger->info('JWT verification refused', ['reason' => $refusal->reason->value]);

            throw new JwtRefusedException($refusal->reason->value, $refusal->getMessage());
        }

        return new VerifiedJwt($jwt->headerJson, $jwt->claimsJson, $jwt->header, $jwt->claims);
    }
}
