<?php

declare(strict_types=1);

namespace App\Core\Application\Jwt;

final class JwtRefusedException extends \RuntimeException
{
    public function __construct(
        public readonly string $reason,
        string $message,
    ) {
        parent::__construct($message);
    }
}
