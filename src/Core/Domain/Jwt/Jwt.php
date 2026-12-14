<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * A JWT signed as a JWS (RFC 7519, section 7.1). Signing checks, in this order, that the key can sign, then the type,
 * then the claims, and signs the claims text as given, byte for byte.
 */
final class Jwt
{
    // Letters, digits, `+`, `-`, `.` and `_`: the header needs no escaping, and `application/` is refused.
    private const string TYPE = '/\A[A-Za-z0-9+\-._]+\z/';

    // The value contains `:`, but does not start with a URI scheme followed by `:` (RFC 7519, section 2).
    private const string NOT_A_URI = '/\A(?![A-Za-z][A-Za-z0-9+\-.]*:).*:/s';

    public static function sign(string $type, string $claimsJson, Key $key): string
    {
        $key->assertCanSign();

        if (preg_match(self::TYPE, $type) !== 1) {
            throw new RefusalException(RefusalReason::InvalidType, 'The type is not made of the allowed characters.');
        }

        $claims = self::wellTypedClaims($claimsJson);
        if ($claims === null || !self::followsTheUriRule($claims)) {
            throw new RefusalException(RefusalReason::InvalidClaims, 'The claims are not a JSON object of well-typed registered claims.');
        }

        return Jws::sign(self::header($type, $key), $claimsJson, $key);
    }

    /**
     * Verifies, in this order, that the key can verify, then the JWS, then the type, then that the claims are a JSON
     * object of well-typed registered claims, then the issuer, then the audience, then the expiration, then `nbf`. The
     * URI rule of the signature does not apply here.
     */
    public static function verify(string $token, Key $key, Expectations $expectations, int $now): DecodedJwt
    {
        $key->assertCanVerify();

        return self::withExpectedClaims(Jws::verify($token, $key), $expectations, $now);
    }

    /**
     * Verifies the JWS with the key of the set that its `kid` designates, then checks the JWT as `verify` does: the
     * key is checked once chosen, after the header.
     */
    public static function verifyWithKeySet(string $token, JwkSet $keys, Expectations $expectations, int $now): DecodedJwt
    {
        return self::withExpectedClaims(Jws::verifyWithKeySet($token, $keys), $expectations, $now);
    }

    /**
     * Checks a verified JWS, in this order: the type, then that the claims are a JSON object of well-typed registered
     * claims, then the issuer, then the audience, then the expiration, then `nbf`.
     */
    private static function withExpectedClaims(DecodedJws $jws, Expectations $expectations, int $now): DecodedJwt
    {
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

        return new DecodedJwt($jws->headerJson, $jws->payload, $jws->header, $claims->toArray());
    }

    /**
     * `alg`, `typ`, then the `kid` of the key when it has one, written as `json_encode` writes it without option.
     */
    private static function header(string $type, Key $key): string
    {
        $kid = $key->kid();
        $kidMember = $kid === null ? '' : ',"kid":' . json_encode($kid, \JSON_THROW_ON_ERROR);

        return \sprintf('{"alg":"%s","typ":"%s"%s}', $key->algorithm()->value, $type, $kidMember);
    }

    /**
     * `exp` is required unless waived, then a present `exp` is checked even with the waiver, then `nbf`. `exp` and
     * `nbf` may be decimals: they are compared as they are, never rounded.
     *
     * @param JsonObject $claims well typed: `exp` and `nbf`, when present, are numbers
     */
    private static function checkTheValidityPeriod(JsonObject $claims, Expectations $expectations, int $now): void
    {
        /** @var int|float|null $expiration */
        $expiration = $claims->value('exp');
        /** @var int|float|null $notBefore */
        $notBefore = $claims->value('nbf');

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
     * `iss` is the expected issuer, character for character. A null issuer is the waiver: no check.
     */
    private static function hasTheExpectedIssuer(JsonObject $claims, ?string $expected): bool
    {
        return $expected === null || $claims->value('iss') === $expected;
    }

    /**
     * `aud` is the expected audience or an array that contains it, character for character. With the waiver (a null
     * audience), any `aud`, an empty array included, is refused (RFC 7519, section 4.1.3). An absent `aud` reads as
     * null, which only the waiver matches: the claims are well typed, so a present `aud` is never null.
     */
    private static function hasTheExpectedAudience(JsonObject $claims, ?string $expected): bool
    {
        return \in_array($expected, self::audiences($claims->value('aud')), true);
    }

    /**
     * The two types are compared without regard to case, once `application/` is added to the one that has no `/`.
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
     * Reads the claims, or returns null when they are not a JSON object in UTF-8 whose registered claims have their
     * JSON type. The same check serves the signature and the verification.
     */
    private static function wellTypedClaims(string $claimsJson): ?JsonObject
    {
        $claims = JsonObject::fromJson($claimsJson);
        if ($claims === null) {
            return null;
        }

        foreach ($claims->members() as $name => $value) {
            if (!self::hasItsType($name, $value)) {
                return null;
            }
        }

        return $claims;
    }

    /**
     * The JSON type of each registered claim: a JSON object is never taken for the array that `aud` may be.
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
     * At the signature only: no value of `iss`, `sub` or `aud` contains `:` without starting with a URI
     * scheme. The claims are well typed: `iss` and `sub` are strings, `aud` a string or a list of strings.
     */
    private static function followsTheUriRule(JsonObject $claims): bool
    {
        $values = [$claims->value('iss') ?? '', $claims->value('sub') ?? '', ...self::audiences($claims->value('aud') ?? [])];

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
