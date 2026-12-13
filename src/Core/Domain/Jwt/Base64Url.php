<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * Base64url without padding (RFC 7515, section 2). Decoding is strict: `sodium_base642bin` refuses white space,
 * padding, the standard alphabet and any other writing of the same bytes, where `base64_decode` accepts them.
 */
final class Base64Url
{
    public static function encode(string $bytes): string
    {
        return sodium_bin2base64($bytes, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    public static function decode(string $text): ?string
    {
        try {
            return sodium_base642bin($text, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (\SodiumException) {
            return null;
        }
    }
}
