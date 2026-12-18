<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

final class Jws
{
    public static function sign(string $headerJson, string $payload, Key $key): string
    {
        $signingInput = Base64Url::encode($headerJson) . '.' . Base64Url::encode($payload);

        return $signingInput . '.' . Base64Url::encode($key->sign($signingInput));
    }

    public static function verify(string $token, Key $key): DecodedJws
    {
        return self::verifyWithKeyOf($token, static fn(): Key => $key);
    }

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
     * @param \Closure(JsonObject): Key $keyOf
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

    private static function header(string $headerJson): JsonObject
    {
        $header = JsonObject::fromJson($headerJson) ?? throw new RefusalException(RefusalReason::MalformedToken, 'The header is not a JSON object in UTF-8.');
        if (!\is_string($header->value('alg')) || ($header->has('kid') && !\is_string($header->value('kid')))) {
            throw new RefusalException(RefusalReason::MalformedToken, 'The header has no string algorithm, or a key identifier that is not a string.');
        }

        if ($header->has('crit')) {
            throw new RefusalException(RefusalReason::UnsupportedCriticalParameter, 'The header carries a critical parameter.');
        }

        return $header;
    }
}
