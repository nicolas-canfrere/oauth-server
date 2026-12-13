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
     * Steps 3 and 7 of CON-04, and the JSON object of step 4: the token is three parts of strict base64url, its
     * header is a JSON object in UTF-8, and its signature matches the signing input as received.
     */
    public static function verify(string $token, Key $key): DecodedJws
    {
        $parts = explode('.', $token);
        $decoded = array_map(Base64Url::decode(...), $parts);
        if (\count($decoded) !== 3 || \in_array(null, $decoded, true)) {
            throw new RefusalException(RefusalReason::MalformedToken, 'The token is not three parts of strict base64url.');
        }

        [$headerJson, $payload, $signature] = $decoded;
        $header = Json::members($headerJson) ?? throw new RefusalException(RefusalReason::MalformedToken, 'The header is not a JSON object in UTF-8.');
        if (!$key->verify($parts[0] . '.' . $parts[1], $signature)) {
            throw new RefusalException(RefusalReason::InvalidSignature, 'The signature does not match.');
        }

        return new DecodedJws($headerJson, $payload, $header);
    }
}
