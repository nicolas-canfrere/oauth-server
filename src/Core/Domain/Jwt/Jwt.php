<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * A JWT signed as a JWS (RFC 7519, section 7.1). Signing checks, in the order of CON-04, that the key can sign, then
 * the type, then the claims, and signs the claims text as given, byte for byte (DEC-17).
 */
final class Jwt
{
    // Letters, digits, `+`, `-`, `.` and `_` (DEC-26): the header needs no escaping, and `application/` is refused.
    private const string TYPE = '/\A[A-Za-z0-9+\-._]+\z/';

    // The value contains `:`, but does not start with a URI scheme followed by `:` (RFC 7519, section 2).
    private const string NOT_A_URI = '/\A(?![A-Za-z][A-Za-z0-9+\-.]*:).*:/s';

    public static function sign(string $type, string $claimsJson, Key $key): string
    {
        if (!$key->canSign()) {
            throw new RefusalException(RefusalReason::KeyCannotSign, 'The key cannot sign.');
        }

        if (preg_match(self::TYPE, $type) !== 1) {
            throw new RefusalException(RefusalReason::InvalidType, 'The type is not made of the allowed characters.');
        }

        if (!self::areValidClaims($claimsJson)) {
            throw new RefusalException(RefusalReason::InvalidClaims, 'The claims are not a JSON object of well-typed registered claims.');
        }

        $headerJson = \sprintf('{"alg":"%s","typ":"%s"}', $key->algorithm()->value, $type);

        return Jws::sign($headerJson, $claimsJson, $key);
    }

    /**
     * Verifies, in the order of CON-04, that the key can verify, then the JWS, then that the claims are a JSON object.
     */
    public static function verify(string $token, Key $key, Expectations $expectations, int $now): DecodedJwt
    {
        if (!$key->canVerify()) {
            throw new RefusalException(RefusalReason::KeyCannotVerify, 'The key cannot verify.');
        }

        $jws = Jws::verify($token, $key);
        $claims = Json::members($jws->payload) ?? throw new RefusalException(RefusalReason::MalformedClaims, 'The claims are not a JSON object in UTF-8.');

        return new DecodedJwt($jws->headerJson, $jws->payload, $jws->header, $claims);
    }

    private static function areValidClaims(string $claimsJson): bool
    {
        $claims = Json::object($claimsJson);
        if ($claims === null) {
            return false;
        }

        foreach (get_object_vars($claims) as $name => $value) {
            if (!self::hasItsType($name, $value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The JSON type of each registered claim (CON-06). The claims are decoded without the array mode: a JSON array is
     * a list and a JSON object a `\stdClass`, so that `{"0":"b"}` is never taken for an array.
     */
    private static function hasItsType(int|string $name, mixed $value): bool
    {
        return match ($name) {
            'iss', 'sub' => self::isStringOrUri($value),
            'aud' => self::isAudience($value),
            'jti' => \is_string($value),
            'exp', 'nbf', 'iat' => \is_int($value) || \is_float($value) && is_finite($value),
            default => true,
        };
    }

    private static function isAudience(mixed $value): bool
    {
        $audiences = \is_array($value) ? $value : [$value];

        return $audiences === array_filter($audiences, self::isStringOrUri(...));
    }

    private static function isStringOrUri(mixed $value): bool
    {
        return \is_string($value) && preg_match(self::NOT_A_URI, $value) !== 1;
    }
}
