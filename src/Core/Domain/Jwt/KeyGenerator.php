<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * Creates a signing key and writes its private JWK, the only moment a key gives its private members: a loaded key never
 * does. The JWK is JSON text without white space, its `kid` is its thumbprint, and `Key::fromJwk` loads it back.
 */
final class KeyGenerator
{
    // The private members of an RSA JWK, in their order, and the name OpenSSL gives to each.
    private const array RSA_MEMBERS = ['n' => 'n', 'e' => 'e', 'd' => 'd', 'p' => 'p', 'q' => 'q', 'dp' => 'dmp1', 'dq' => 'dmq1', 'qi' => 'iqmp'];

    private const array EC_MEMBERS = ['x', 'y', 'd'];

    // The size is explicit: without it, OpenSSL takes the `default_bits` of its configuration file.
    private const array RSA_OPTIONS = ['private_key_type' => \OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048];

    private const array EC_OPTIONS = ['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];

    public static function generate(string $algorithm): string
    {
        $options = match (Algorithm::tryFrom($algorithm)) {
            Algorithm::RS256 => self::RSA_OPTIONS,
            Algorithm::ES256 => self::EC_OPTIONS,
            default => throw new RefusalException(RefusalReason::UnsupportedAlgorithm, 'No signing key can be generated for this algorithm.'),
        };

        $key = openssl_pkey_new($options) ?: throw new \RuntimeException('OpenSSL cannot generate a key.');

        return self::privateJwk($key, Algorithm::from($algorithm));
    }

    /**
     * Writes the private JWK of an RSA key, or of an EC key on P-256, for its algorithm.
     */
    public static function privateJwk(\OpenSSLAsymmetricKey $key, Algorithm $algorithm): string
    {
        /** @var array{rsa?: array<string, string>, ec?: array<string, string>} $details */
        $details = openssl_pkey_get_details($key);
        $members = isset($details['rsa']) ? self::rsaMembers($details['rsa']) : self::ecMembers($details['ec'] ?? []);
        $head = ['kty' => $algorithm->keyType(), 'use' => 'sig', 'alg' => $algorithm->value];
        // Loading the JWK refuses a key that does not match the algorithm, and gives the thumbprint.
        $kid = Key::fromJwk(self::json([...$head, ...$members]), null)->thumbprint();

        return self::json([...$head, 'kid' => $kid, ...$members]);
    }

    /**
     * @param array<string, string> $components
     *
     * @return array<string, string>
     */
    private static function rsaMembers(array $components): array
    {
        return array_map(static fn(string $component): string => Base64Url::encode($components[$component]), self::RSA_MEMBERS);
    }

    /**
     * OpenSSL strips the leading zero bytes of `x`, `y` and `d`: a JWK writes them on the 32 bytes of the curve.
     *
     * @param array<string, string> $components
     *
     * @return array<string, string>
     */
    private static function ecMembers(array $components): array
    {
        $members = ['crv' => 'P-256'];
        foreach (self::EC_MEMBERS as $member) {
            $members[$member] = Base64Url::encode(str_pad($components[$member], Der::P256_INTEGER_LENGTH, "\x00", \STR_PAD_LEFT));
        }

        return $members;
    }

    /**
     * @param array<string, string> $members
     */
    private static function json(array $members): string
    {
        return json_encode($members, \JSON_THROW_ON_ERROR);
    }
}
