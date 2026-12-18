<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

final class RefusalException extends \DomainException
{
    /**
     * @param literal-string $message
     */
    public function __construct(
        public readonly RefusalReason $reason,
        string $message,
    ) {
        parent::__construct($message);
    }
}
