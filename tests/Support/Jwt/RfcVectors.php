<?php

declare(strict_types=1);

namespace App\Tests\Support\Jwt;

/**
 * Reads the RFC vectors of `doc/specs/jwt/vectors/rfc-vectors.json`, and makes variants of their JWK.
 */
final class RfcVectors
{
    private const string FILE = __DIR__ . '/../../../doc/specs/jwt/vectors/rfc-vectors.json';

    private const array PRIVATE_MEMBERS = ['d', 'p', 'q', 'dp', 'dq', 'qi'];

    // The name OpenSSL gives to each member of an RSA JWK.
    private const array OPENSSL_RSA_COMPONENTS = [
        'n' => 'n',
        'e' => 'e',
        'd' => 'd',
        'p' => 'p',
        'q' => 'q',
        'dp' => 'dmp1',
        'dq' => 'dmq1',
        'qi' => 'iqmp',
    ];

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

    /**
     * Writes the JWK of the vector as JSON text without its private members.
     */
    public static function publicJwkJson(string $vector): string
    {
        return self::jwkJson($vector, remove: self::PRIVATE_MEMBERS);
    }

    /**
     * Builds the private RSA key of the vector from its members, without generating any key.
     */
    public static function rsaPrivateKey(string $vector): \OpenSSLAsymmetricKey
    {
        $components = [];
        foreach (self::OPENSSL_RSA_COMPONENTS as $member => $component) {
            $components[$component] = self::bytes($vector, $member);
        }

        return openssl_pkey_new(['rsa' => $components]) ?: throw new \UnexpectedValueException(\sprintf('OpenSSL refuses the RSA key of the vector "%s".', $vector));
    }

    /**
     * The PEM `SubjectPublicKeyInfo` that OpenSSL writes for the RSA key of the vector.
     */
    public static function rsaPublicPem(string $vector): string
    {
        $details = openssl_pkey_get_details(self::rsaPrivateKey($vector));
        if ($details === false || !\is_string($details['key'] ?? null)) {
            throw new \UnexpectedValueException(\sprintf('OpenSSL gives no public key for the vector "%s".', $vector));
        }

        return $details['key'];
    }

    public static function token(string $vector): string
    {
        $token = self::vector($vector)['token'];
        if (!\is_string($token)) {
            throw new \UnexpectedValueException(\sprintf('The vector "%s" has no token.', $vector));
        }

        return $token;
    }

    /**
     * @return string a base64url member of the JWK of the vector, as it is written there
     */
    public static function member(string $vector, string $name): string
    {
        $member = self::jwk($vector)[$name] ?? null;
        if (!\is_string($member)) {
            throw new \UnexpectedValueException(\sprintf('The vector "%s" has no string member "%s".', $vector, $name));
        }

        return $member;
    }

    /**
     * @return string the raw bytes of a base64url member of the JWK of the vector
     */
    public static function bytes(string $vector, string $name): string
    {
        return self::decode(self::member($vector, $name));
    }

    /**
     * @return string the raw bytes of a base64url text, such as a part of the token of a vector
     */
    public static function decode(string $text): string
    {
        $bytes = base64_decode(strtr($text, '-_', '+/'), true);
        if ($bytes === false) {
            throw new \UnexpectedValueException('The text is not base64url.');
        }

        return $bytes;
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
