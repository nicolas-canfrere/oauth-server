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
        $parts = explode('.', $token);
        $decoded = array_map(Base64Url::decode(...), $parts);
        if (\count($decoded) !== 3 || \in_array(null, $decoded, true)) {
            throw new RefusalException(RefusalReason::MalformedToken, 'The token is not three parts of strict base64url.');
        }

        [$headerJson, $payload, $signature] = $decoded;
        $header = self::header($headerJson, $key);
        if (!$key->verify($parts[0] . '.' . $parts[1], $signature)) {
            throw new RefusalException(RefusalReason::InvalidSignature, 'The signature does not match.');
        }

        return new DecodedJws($headerJson, $payload, $header);
    }

    /**
     * Reads the header, and checks it before the signature: a JSON object in UTF-8 with a string `alg`, a string
     * `kid` when it has one and no `crit`, whose `alg` is the algorithm of the key.
     *
     * @return array<mixed>
     */
    private static function header(string $headerJson, Key $key): array
    {
        $header = Json::members($headerJson) ?? throw new RefusalException(RefusalReason::MalformedToken, 'The header is not a JSON object in UTF-8.');
        $algorithm = $header['alg'] ?? null;
        if (!\is_string($algorithm) || (\array_key_exists('kid', $header) && !\is_string($header['kid']))) {
            throw new RefusalException(RefusalReason::MalformedToken, 'The header has no string algorithm, or a key identifier that is not a string.');
        }

        // No extension is understood: `crit` is refused whatever its value, even when it is malformed.
        if (\array_key_exists('crit', $header)) {
            throw new RefusalException(RefusalReason::UnsupportedCriticalParameter, 'The header carries a critical parameter.');
        }

        if ($algorithm !== $key->algorithm()->value) {
            throw new RefusalException(RefusalReason::AlgorithmMismatch, 'The algorithm of the token is not the algorithm of the key.');
        }

        return $header;
    }
}
