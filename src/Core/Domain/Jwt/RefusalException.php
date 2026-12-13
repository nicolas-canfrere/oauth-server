<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * A key, a signature or a verification refused by the domain. The message is a fixed English sentence: it never
 * carries a value read from the key, the token or the claims (INV-15).
 */
final class RefusalException extends \DomainException
{
    public function __construct(
        public readonly RefusalReason $reason,
        string $message,
    ) {
        parent::__construct($message);
    }
}
