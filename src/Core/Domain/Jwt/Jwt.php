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

        $claims = self::wellTypedClaims($claimsJson);
        if ($claims === null || !self::followsTheUriRule($claims)) {
            throw new RefusalException(RefusalReason::InvalidClaims, 'The claims are not a JSON object of well-typed registered claims.');
        }

        $headerJson = \sprintf('{"alg":"%s","typ":"%s"}', $key->algorithm()->value, $type);

        return Jws::sign($headerJson, $claimsJson, $key);
    }

    /**
     * Verifies, in the order of CON-04, that the key can verify, then the JWS, then the type, then that the claims are
     * a JSON object of well-typed registered claims, then the issuer, then the audience, then the expiration, then
     * `nbf`. The URI rule of the signature does not apply here (DEC-25).
     */
    public static function verify(string $token, Key $key, Expectations $expectations, int $now): DecodedJwt
    {
        if (!$key->canVerify()) {
            throw new RefusalException(RefusalReason::KeyCannotVerify, 'The key cannot verify.');
        }

        $jws = Jws::verify($token, $key);
        if (!self::hasTheExpectedType($jws->header, $expectations->type)) {
            throw new RefusalException(RefusalReason::UnexpectedType, 'The type of the token is not the expected type.');
        }

        $claims = self::wellTypedClaims($jws->payload) ?? throw new RefusalException(RefusalReason::MalformedClaims, 'The claims are not a JSON object of well-typed registered claims.');

        if (!self::hasTheExpectedIssuer($claims, $expectations->issuer)) {
            throw new RefusalException(RefusalReason::IssuerMismatch, 'The issuer of the token is not the expected issuer.');
        }

        if (!self::hasTheExpectedAudience($claims, $expectations->audience)) {
            throw new RefusalException(RefusalReason::AudienceMismatch, 'The audience of the token is not the expected audience.');
        }

        self::checkTheValidityPeriod($claims, $expectations, $now);

        return new DecodedJwt($jws->headerJson, $jws->payload, $jws->header, $claims);
    }

    /**
     * Steps 12 to 14 of CON-04 (INV-36 to INV-38): `exp` is required unless waived, and a present `exp` is checked
     * even with the waiver. `exp` and `nbf` may be decimals: they are compared as they are, never rounded.
     *
     * @param array<mixed> $claims well typed: `exp` and `nbf`, when present, are numbers (CON-06)
     */
    private static function checkTheValidityPeriod(array $claims, Expectations $expectations, int $now): void
    {
        /** @var int|float|null $expiration */
        $expiration = $claims['exp'] ?? null;
        /** @var int|float|null $notBefore */
        $notBefore = $claims['nbf'] ?? null;

        if ($expiration === null && $expectations->expirationRequired) {
            throw new RefusalException(RefusalReason::MissingExpiration, 'The token has no expiration.');
        }

        if ($expiration !== null && $now >= $expiration + $expectations->leeway) {
            throw new RefusalException(RefusalReason::Expired, 'The token has expired.');
        }

        if ($notBefore !== null && $now < $notBefore - $expectations->leeway) {
            throw new RefusalException(RefusalReason::NotYetValid, 'The token is not valid yet.');
        }
    }

    /**
     * INV-33: `iss` is the expected issuer, character for character. A null issuer is the waiver: no check.
     *
     * @param array<mixed> $claims
     */
    private static function hasTheExpectedIssuer(array $claims, ?string $expected): bool
    {
        return $expected === null || ($claims['iss'] ?? null) === $expected;
    }

    /**
     * INV-34 and INV-35: `aud` is the expected audience or an array that contains it, character for character. With
     * the waiver (a null audience), any `aud`, an empty array included, is refused (RFC 7519, section 4.1.3).
     *
     * @param array<mixed> $claims
     */
    private static function hasTheExpectedAudience(array $claims, ?string $expected): bool
    {
        if (!\array_key_exists('aud', $claims)) {
            return $expected === null;
        }

        return \in_array($expected, self::audiences($claims['aud']), true);
    }

    /**
     * INV-31: the two types are compared without regard to case, once `application/` is added to the one that has no
     * `/`.
     *
     * @param array<mixed> $header
     */
    private static function hasTheExpectedType(array $header, string $expected): bool
    {
        $type = $header['typ'] ?? null;

        return \is_string($type) && self::mediaType($type) === self::mediaType($expected);
    }

    private static function mediaType(string $type): string
    {
        $type = strtolower($type);

        return str_contains($type, '/') ? $type : 'application/' . $type;
    }

    /**
     * Decodes the claims in array mode, or returns null when they are not a JSON object in UTF-8 whose registered
     * claims have the JSON type of CON-06. The same check serves the signature and the verification.
     *
     * @return array<mixed>|null
     */
    private static function wellTypedClaims(string $claimsJson): ?array
    {
        $claims = Json::object($claimsJson);
        if ($claims === null) {
            return null;
        }

        foreach (get_object_vars($claims) as $name => $value) {
            if (!self::hasItsType($name, $value)) {
                return null;
            }
        }

        return Json::members($claimsJson);
    }

    /**
     * The JSON type of each registered claim (CON-06). The claims are decoded without the array mode: a JSON array is
     * a list and a JSON object a `\stdClass`, so that `{"0":"b"}` is never taken for an array.
     */
    private static function hasItsType(int|string $name, mixed $value): bool
    {
        return match ($name) {
            'iss', 'sub', 'jti' => \is_string($value),
            'aud' => self::isAudience($value),
            'exp', 'nbf', 'iat' => \is_int($value) || (\is_float($value) && is_finite($value)),
            default => true,
        };
    }

    private static function isAudience(mixed $value): bool
    {
        $audiences = self::audiences($value);

        return $audiences === array_filter($audiences, \is_string(...));
    }

    /**
     * INV-21, at the signature only: no value of `iss`, `sub` or `aud` contains `:` without starting with a URI
     * scheme. The claims are well typed: `iss` and `sub` are strings, `aud` a string or a list of strings.
     *
     * @param array<mixed> $claims
     */
    private static function followsTheUriRule(array $claims): bool
    {
        $values = [$claims['iss'] ?? '', $claims['sub'] ?? '', ...self::audiences($claims['aud'] ?? [])];

        return preg_grep(self::NOT_A_URI, $values) === [];
    }

    /**
     * `aud` is a single value or an array of values: reads either as an array.
     *
     * @return array<mixed>
     */
    private static function audiences(mixed $value): array
    {
        return \is_array($value) ? $value : [$value];
    }
}
