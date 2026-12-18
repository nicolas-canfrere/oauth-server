<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

final class Jwt
{
    private const string TYPE = '/\A[A-Za-z0-9+\-._]+\z/';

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

    public static function verify(string $token, Key $key, Expectations $expectations, int $now): DecodedJwt
    {
        $key->assertCanVerify();

        return self::withExpectedClaims(Jws::verify($token, $key), $expectations, $now);
    }

    public static function verifyWithKeySet(string $token, JwkSet $keys, Expectations $expectations, int $now): DecodedJwt
    {
        return self::withExpectedClaims(Jws::verifyWithKeySet($token, $keys), $expectations, $now);
    }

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

    private static function header(string $type, Key $key): string
    {
        $kid = $key->kid();
        $kidMember = $kid === null ? '' : ',"kid":' . json_encode($kid, \JSON_THROW_ON_ERROR);

        return \sprintf('{"alg":"%s","typ":"%s"%s}', $key->algorithm()->value, $type, $kidMember);
    }

    /**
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

    private static function hasTheExpectedIssuer(JsonObject $claims, ?string $expected): bool
    {
        return $expected === null || $claims->value('iss') === $expected;
    }

    /**
     * With the waiver (a null audience), any `aud`, an empty array included, is refused (RFC 7519, section 4.1.3).
     */
    private static function hasTheExpectedAudience(JsonObject $claims, ?string $expected): bool
    {
        return \in_array($expected, self::audiences($claims->value('aud')), true);
    }

    /**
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

    private static function followsTheUriRule(JsonObject $claims): bool
    {
        $values = [$claims->value('iss') ?? '', $claims->value('sub') ?? '', ...self::audiences($claims->value('aud') ?? [])];

        return preg_grep(self::NOT_A_URI, $values) === [];
    }

    /**
     * @return array<mixed>
     */
    private static function audiences(mixed $value): array
    {
        return \is_array($value) ? $value : [$value];
    }
}
