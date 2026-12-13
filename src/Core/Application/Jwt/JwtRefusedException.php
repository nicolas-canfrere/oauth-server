<?php

declare(strict_types=1);

namespace App\Core\Application\Jwt;

/**
 * A refusal of a JWT use case (CON-03). The reason is one of CON-04, and the message a fixed English sentence: it
 * never carries a value read from the key, the token or the claims (INV-15).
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
