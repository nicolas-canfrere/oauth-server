<?php

declare(strict_types=1);

namespace App\Tests\Support\Jwt;

/**
 * Reads the RFC vectors of `doc/specs/jwt/vectors/rfc-vectors.json`, and makes variants of their JWK.
 */
final class RfcVectors
{
    private const string FILE = __DIR__ . '/../../../doc/specs/jwt/vectors/rfc-vectors.json';

    /**
     * @return array<string, mixed>
     */
    public static function jwk(string $vector): array
    {
        $jwk = self::vector($vector)['jwk'];
        if (!\is_array($jwk)) {
            throw new \UnexpectedValueException(\sprintf('The vector "%s" has no JWK.', $vector));
        }

        /** @var array<string, mixed> $jwk */
        return $jwk;
    }

    /**
     * Writes the JWK of the vector as JSON text, after removing the members of `$remove`, then setting those of
     * `$set`.
     *
     * @param array<string, mixed> $set
     * @param list<string>         $remove
     */
    public static function jwkJson(string $vector, array $set = [], array $remove = []): string
    {
        $jwk = array_diff_key(self::jwk($vector), array_flip($remove));

        return json_encode([...$jwk, ...$set], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }

    public static function token(string $vector): string
    {
        $token = self::vector($vector)['token'];
        if (!\is_string($token)) {
            throw new \UnexpectedValueException(\sprintf('The vector "%s" has no token.', $vector));
        }

        return $token;
    }

    public static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /**
     * @return array<mixed>
     */
    private static function vector(string $vector): array
    {
        $vectors = json_decode((string) file_get_contents(self::FILE), true, flags: \JSON_THROW_ON_ERROR);
        if (!\is_array($vectors) || !\is_array($vectors[$vector] ?? null)) {
            throw new \UnexpectedValueException(\sprintf('The vector "%s" does not exist.', $vector));
        }

        return $vectors[$vector];
    }
}
