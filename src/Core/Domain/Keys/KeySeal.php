<?php

declare(strict_types=1);

namespace App\Core\Domain\Keys;

use App\Core\Domain\Jwt\Key;
use App\Core\Domain\Jwt\RefusalException;
use App\Core\Domain\Jwt\RefusalReason;

final readonly class KeySeal
{
    private string $secret;

    /**
     * @param string $base64Secret the standard base64 of exactly 32 bytes, with its padding
     */
    public function __construct(#[\SensitiveParameter] string $base64Secret)
    {
        $secret = self::decode($base64Secret);
        if ($secret === null || \strlen($secret) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RefusalException(RefusalReason::InvalidConfiguration, 'The key encryption secret is not the base64 of 32 bytes.');
        }

        $this->secret = $secret;
    }

    public function seal(string $privateJwk): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return $nonce . sodium_crypto_secretbox($privateJwk, $nonce, $this->secret);
    }

    public function open(string $sealed, string $kid): Key
    {
        $privateJwk = $this->decrypt($sealed);
        if ($privateJwk !== null) {
            try {
                $key = Key::fromJwk($privateJwk, null);
                if ($key->thumbprint() === $kid) {
                    return $key;
                }
            } catch (RefusalException) {
            }
        }

        throw new RefusalException(RefusalReason::UnreadableKey, 'The sealed key cannot be opened into the key of its kid.');
    }

    private function decrypt(string $sealed): ?string
    {
        try {
            $privateJwk = sodium_crypto_secretbox_open(
                substr($sealed, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                substr($sealed, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                $this->secret,
            );
        } catch (\SodiumException) {
            return null;
        }

        return $privateJwk === false ? null : $privateJwk;
    }

    /**
     * `sodium_base642bin` with the original variant requires the padding and refuses any character out of the
     * standard alphabet, where `base64_decode` accepts some of them.
     */
    private static function decode(#[\SensitiveParameter] string $base64): ?string
    {
        try {
            return sodium_base642bin($base64, SODIUM_BASE64_VARIANT_ORIGINAL);
        } catch (\SodiumException) {
            return null;
        }
    }
}
