<?php

declare(strict_types=1);

namespace App\Core\Domain\Clients;

final class ClientId
{
    public static function isWellFormed(string $value): bool
    {
        return preg_match('/\A[A-Za-z0-9_-]{22}\z/', $value) === 1;
    }
}
