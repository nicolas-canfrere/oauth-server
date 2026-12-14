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

    /**
     * Verifies, in this order, that the token is three parts of strict base64url, its header is a JSON object in UTF-8
     * with a string `alg`, a string `kid` when it has one and no `crit`, its `alg` is the algorithm of the key, and
     * its signature matches the signing input as received. No other header parameter is read: the key never comes
     * from the token.
     */
    public static function verify(string $token, Key $key): DecodedJws
    {
        return self::verifyWithKeyOf($token, static fn(): Key => $key);
    }

    /**
     * Verifies as `verify` does, with the key of the set that the `kid` of the header designates, chosen once the
     * header is checked and before its `alg` is compared: a header without `kid` is refused, then the chosen key must
     * be allowed to verify. The `kid` serves only to choose the key, and only this key is tried.
     */
    public static function verifyWithKeySet(string $token, JwkSet $keys): DecodedJws
    {
        return self::verifyWithKeyOf($token, static function (JsonObject $header) use ($keys): Key {
            $kid = $header->value('kid');
            if (!\is_string($kid)) {
                throw new RefusalException(RefusalReason::MissingKeyId, 'The header has no key identifier.');
            }

            $key = $keys->key($kid);
            $key->assertCanVerify();

            return $key;
        });
    }

    /**
     * @param \Closure(JsonObject): Key $keyOf gives the key that verifies, from the checked header
     */
    private static function verifyWithKeyOf(string $token, \Closure $keyOf): DecodedJws
    {
        $parts = explode('.', $token);
        $decoded = array_map(Base64Url::decode(...), $parts);
        if (\count($decoded) !== 3 || \in_array(null, $decoded, true)) {
            throw new RefusalException(RefusalReason::MalformedToken, 'The token is not three parts of strict base64url.');
        }

        [$headerJson, $payload, $signature] = $decoded;
        $header = self::header($headerJson);
        $key = $keyOf($header);
        if ($header->value('alg') !== $key->algorithm()->value) {
            throw new RefusalException(RefusalReason::AlgorithmMismatch, 'The algorithm of the token is not the algorithm of the key.');
        }

        if (!$key->verify($parts[0] . '.' . $parts[1], $signature)) {
            throw new RefusalException(RefusalReason::InvalidSignature, 'The signature does not match.');
        }

        return new DecodedJws($headerJson, $payload, $header->toArray());
    }

    /**
     * Reads the header, and checks it before any key: a JSON object in UTF-8 with a string `alg`, a string `kid` when
     * it has one and no `crit`.
     */
    private static function header(string $headerJson): JsonObject
    {
        $header = JsonObject::fromJson($headerJson) ?? throw new RefusalException(RefusalReason::MalformedToken, 'The header is not a JSON object in UTF-8.');
        if (!\is_string($header->value('alg')) || ($header->has('kid') && !\is_string($header->value('kid')))) {
            throw new RefusalException(RefusalReason::MalformedToken, 'The header has no string algorithm, or a key identifier that is not a string.');
        }

        // No extension is understood: `crit` is refused whatever its value, even when it is malformed.
        if ($header->has('crit')) {
            throw new RefusalException(RefusalReason::UnsupportedCriticalParameter, 'The header carries a critical parameter.');
        }

        return $header;
    }
}
