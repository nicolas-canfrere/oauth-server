<?php

declare(strict_types=1);

namespace App\Core\Domain\Clients;

use App\Core\Domain\Jwt\RefusalException;
use App\Core\Domain\Jwt\RefusalReason;

enum AuthenticationMethod: string
{
    case ClientSecret = 'client_secret';
    case None = 'none';

    public function usesSecret(): bool
    {
        return $this === self::ClientSecret;
    }

    public static function named(string $name): self
    {
        return self::tryFrom($name) ?? throw new RefusalException(
            RefusalReason::UnsupportedAuthenticationMethod,
            'The authentication method is not client_secret or none.',
        );
    }
}
