<?php

declare(strict_types=1);

namespace App\Core\Domain\Clients;

use App\Core\Domain\Jwt\Base64Url;

final class ClientSecret
{
    public static function generate(): string
    {
        return Base64Url::encode(random_bytes(32));
    }

    public static function hash(#[\SensitiveParameter] string $secret): string
    {
        return hash('sha256', $secret);
    }
}
