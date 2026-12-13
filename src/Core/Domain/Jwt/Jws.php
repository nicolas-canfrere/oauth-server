<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * The JWS compact serialization (RFC 7515, section 7.1): three base64url parts joined by dots.
 */
final class Jws
{
    public static function sign(string $headerJson, string $payload, Key $key): string
    {
        $signingInput = Base64Url::encode($headerJson) . '.' . Base64Url::encode($payload);

        return $signingInput . '.' . Base64Url::encode($key->sign($signingInput));
    }
}
