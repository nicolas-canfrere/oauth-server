<?php

declare(strict_types=1);

namespace App\Core\Application\Jwt;

use App\Core\Domain\Jwt\Expectations;
use App\Core\Domain\Jwt\JwkSet;
use App\Core\Domain\Jwt\Jwt;
use App\Core\Domain\Jwt\RefusalException;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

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
