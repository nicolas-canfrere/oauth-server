<?php

declare(strict_types=1);

namespace App\Core\Domain\Clients;

use App\Core\Domain\Jwt\Base64Url;

final class ClientId
{
    public static function generate(): string
    {
        return Base64Url::encode(random_bytes(16));
    }

    public static function isWellFormed(string $value): bool
    {
        return preg_match('/\A[A-Za-z0-9_-]{22}\z/', $value) === 1;
    }
}
