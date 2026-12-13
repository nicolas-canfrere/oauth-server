<?php

declare(strict_types=1);

namespace App\Core\Application\Jwt;

/**
 * A refusal of a JWT use case. The reason is a value of the closed list of refusal reasons, and the message a fixed
 * English sentence: it never carries a value read from the key, the token or the claims.
 */
final class JwtRefusedException extends \RuntimeException
{
    public function __construct(
        public readonly string $reason,
        string $message,
    ) {
        parent::__construct($message);
    }
}
