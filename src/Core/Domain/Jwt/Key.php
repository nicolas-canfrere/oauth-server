<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * A key bound to exactly one algorithm (INV-01), loaded from a JWK with the checks of CON-04 in their order.
 */
final class Key
{
    private const int MINIMUM_SECRET_LENGTH = 32;

    private const string CURVE = 'P-256';

    private const string OPENSSL_CURVE = 'prime256v1';

    private const int COORDINATE_LENGTH = 32;

    // R then S, each on the length of a coordinate (INV-18).
    private const int ECDSA_SIGNATURE_LENGTH = 2 * self::COORDINATE_LENGTH;

    private const int MINIMUM_MODULUS_BITS = 2048;

    // The members of an RSA JWK that come all together or not at all.
    private const array RSA_PRIME_MEMBERS = ['p', 'q', 'dp', 'dq', 'qi'];

    // The private members of an RSA JWK, and the name OpenSSL gives to each.
    private const array RSA_PRIVATE_COMPONENTS = ['d' => 'd', 'p' => 'p', 'q' => 'q', 'dp' => 'dmp1', 'dq' => 'dmq1', 'qi' => 'iqmp'];

    private const array OPERATIONS = ['sign', 'verify'];

    /**
     * @param array<string>|null    $operations    the `key_ops` of the JWK, or null when it has none
     * @param string|null           $kid           the `kid` of the JWK, or null when it has none
     * @param bool                  $private       true for an `oct` key, and for an asymmetric key whose JWK has `d`
     * @param string                $secret        the `k` of an `oct` key, empty for an asymmetric key
     * @param array<string, string> $publicMembers the members of the public form that follow `kid`, as the JWK
     *                                             writes them, empty for an `oct` key
     * @param \OpenSSLAsymmetricKey|null $publicKey  the public part of an asymmetric key, null for an `oct` key
     * @param \OpenSSLAsymmetricKey|null $privateKey the private part of an asymmetric key, null for a public key
     */
    private function __construct(
        private readonly Algorithm $algorithm,
        private readonly ?array $operations,
        private readonly ?string $kid,
        private readonly bool $private,
        private readonly string $secret = '',
        private readonly array $publicMembers = [],
        private readonly ?\OpenSSLAsymmetricKey $publicKey = null,
        private readonly ?\OpenSSLAsymmetricKey $privateKey = null,
    ) {}

    public static function fromJwk(string $jwk, ?string $algorithm): self
    {
        $members = Jwk::fromJson($jwk);

        return match ($members->string('kty')) {
            'oct' => self::fromOctJwk($members, $algorithm),
            'RSA' => self::fromRsaJwk($members, $algorithm),
            'EC' => self::fromEcJwk($members, $algorithm),
            default => throw new RefusalException(RefusalReason::UnsupportedKey, 'The key type is not supported.'),
        };
    }

    public function algorithm(): Algorithm
    {
        return $this->algorithm;
    }

    /**
     * The public form of an asymmetric key (INV-14, CON-07): JSON text without white space, members in this order.
     */
    public function publicJwk(): string
    {
        if ($this->publicMembers === []) {
            throw new RefusalException(RefusalReason::NoPublicForm, 'A symmetric key has no public form.');
        }

        return json_encode([
            'kty' => $this->algorithm->keyType(),
            'alg' => $this->algorithm->value,
            ...($this->kid === null ? [] : ['kid' => $this->kid]),
            ...$this->publicMembers,
        ], \JSON_THROW_ON_ERROR);
    }

    public function canSign(): bool
    {
        return $this->private && $this->allows('sign');
    }

    public function canVerify(): bool
    {
        return $this->allows('verify');
    }

    /**
     * @return string the raw bytes of the signature
     */
    public function sign(string $signingInput): string
    {
        if (!$this->canSign()) {
            throw new RefusalException(RefusalReason::KeyCannotSign, 'The key cannot sign.');
        }

        // Only an asymmetric key holds an OpenSSL key: an `oct` key signs with its secret.
        if ($this->privateKey === null) {
            return $this->hmac($signingInput);
        }

        $signature = $this->signedWithOpenSsl($signingInput, $this->privateKey);

        return $this->algorithm === Algorithm::ES256 ? Der::ecdsaSignatureToRaw($signature) : $signature;
    }

    public function verify(string $signingInput, string $signature): bool
    {
        if (!$this->canVerify()) {
            throw new RefusalException(RefusalReason::KeyCannotVerify, 'The key cannot verify.');
        }

        if ($this->publicKey === null) {
            // Constant-time comparison (RFC7518-3.2-2, DEC-24): never `===`.
            return hash_equals($this->hmac($signingInput), $signature);
        }

        if ($this->algorithm !== Algorithm::ES256) {
            return $this->verifiedWithOpenSsl($signingInput, $signature);
        }

        // Any other length is refused before the conversion, which would drop the zero bytes in excess (INV-28).
        return \strlen($signature) === self::ECDSA_SIGNATURE_LENGTH
            && $this->verifiedWithOpenSsl($signingInput, Der::rawToEcdsaSignature($signature));
    }

    private static function fromOctJwk(Jwk $members, ?string $requested): self
    {
        $secret = $members->bytes('k');
        [$algorithm, $operations, $kid] = self::declaredUsage($members, $requested, 'oct');
        if (\strlen($secret) < self::MINIMUM_SECRET_LENGTH) {
            throw new RefusalException(RefusalReason::WeakKey, 'The key is too short.');
        }

        return new self($algorithm, $operations, $kid, true, $secret);
    }

    private static function fromRsaJwk(Jwk $members, ?string $requested): self
    {
        $public = ['n' => self::rsaInteger($members, 'n'), 'e' => self::rsaInteger($members, 'e')];
        $components = $public;
        foreach (self::RSA_PRIVATE_COMPONENTS as $member => $component) {
            if ($members->has($member)) {
                $components[$component] = self::rsaInteger($members, $member);
            }
        }

        $private = $members->has('d');
        self::checkRsaPrimes($members, $private);
        [$algorithm, $operations, $kid] = self::declaredUsage($members, $requested, 'RSA');
        if (self::bitLength($public['n']) < self::MINIMUM_MODULUS_BITS) {
            throw new RefusalException(RefusalReason::WeakKey, 'The modulus of the key is too short.');
        }

        // Built from n and e even for a private key: `openssl_verify` refuses a private RSA key built from its members.
        $pem = \sprintf("-----BEGIN PUBLIC KEY-----\n%s\n-----END PUBLIC KEY-----", base64_encode(Der::rsaSubjectPublicKeyInfo($public['n'], $public['e'])));
        $publicKey = self::built(openssl_pkey_get_public($pem));
        // OpenSSL refuses no RSA key built from its members, even a wrong one: the signature checks it (INV-41).
        $privateKey = $private ? self::built(openssl_pkey_new(['rsa' => $components])) : null;

        $publicMembers = ['n' => $members->string('n'), 'e' => $members->string('e')];

        return new self($algorithm, $operations, $kid, $private, '', $publicMembers, $publicKey, $privateKey);
    }

    /**
     * The prime factors and their exponents come all together, and only with `d` (INV-10).
     */
    private static function checkRsaPrimes(Jwk $members, bool $private): void
    {
        $present = \count(array_filter(self::RSA_PRIME_MEMBERS, $members->has(...)));
        if ($present > 0 && ($present < \count(self::RSA_PRIME_MEMBERS) || !$private)) {
            throw new RefusalException(RefusalReason::MalformedKey, 'The private members of the key are incomplete.');
        }
    }

    /**
     * An RSA integer is written in the fewest bytes: a leading zero byte is refused (INV-05).
     */
    private static function rsaInteger(Jwk $members, string $name): string
    {
        $bytes = $members->bytes($name);
        if (str_starts_with($bytes, "\x00")) {
            throw new RefusalException(RefusalReason::MalformedKey, 'An integer of the key starts with a zero byte.');
        }

        return $bytes;
    }

    /**
     * The integer has no leading zero byte: only its first byte may have unused high bits.
     */
    private static function bitLength(string $integer): int
    {
        return 8 * \strlen($integer) - 8 + \strlen(decbin(\ord($integer[0] ?? "\x00")));
    }

    private static function fromEcJwk(Jwk $members, ?string $requested): self
    {
        $curve = $members->value('crv');
        if (\is_string($curve) && $curve !== self::CURVE) {
            throw new RefusalException(RefusalReason::UnsupportedKey, 'The curve of the key is not supported.');
        }

        $members->string('crv');
        $x = self::coordinate($members, 'x');
        $y = self::coordinate($members, 'y');
        $d = $members->has('d') ? self::coordinate($members, 'd') : null;
        [$algorithm, $operations, $kid] = self::declaredUsage($members, $requested, 'EC');
        // Built from x and y even for a private key: OpenSSL accepts a d that does not match the point (DEC-19).
        $publicKey = self::built(openssl_pkey_new(['ec' => ['curve_name' => self::OPENSSL_CURVE, 'x' => $x, 'y' => $y]]));
        $privateKey = $d === null ? null : self::ecPrivateKey($publicKey, $d);

        $publicMembers = ['crv' => self::CURVE, 'x' => $members->string('x'), 'y' => $members->string('y')];

        return new self($algorithm, $operations, $kid, $d !== null, '', $publicMembers, $publicKey, $privateKey);
    }

    /**
     * Refuses a `d` whose public point is not the one of `x` and `y` (INV-09).
     */
    private static function ecPrivateKey(\OpenSSLAsymmetricKey $publicKey, string $d): \OpenSSLAsymmetricKey
    {
        $privateKey = self::built(openssl_pkey_new(['ec' => ['curve_name' => self::OPENSSL_CURVE, 'd' => $d]]));
        // The PEM, not the x and y of the details: OpenSSL strips their leading zero bytes.
        if (self::built(openssl_pkey_get_details($privateKey))['key'] !== self::built(openssl_pkey_get_details($publicKey))['key']) {
            throw new RefusalException(RefusalReason::InvalidKey, 'The private key does not match the public point.');
        }

        return $privateKey;
    }

    private static function coordinate(Jwk $members, string $name): string
    {
        $bytes = $members->bytes($name);
        if (\strlen($bytes) !== self::COORDINATE_LENGTH) {
            throw new RefusalException(RefusalReason::MalformedKey, 'A member of the key does not have the length of the curve.');
        }

        return $bytes;
    }

    /**
     * The only place where a failure of OpenSSL becomes a refusal.
     *
     * @template T
     *
     * @param T|false $result
     *
     * @return T
     */
    private static function built(mixed $result): mixed
    {
        return $result === false ? throw new RefusalException(RefusalReason::InvalidKey, 'OpenSSL refuses the key.') : $result;
    }

    /**
     * The checks shared by every key type: steps 3 (`key_ops`, `alg`, `kid`) to 7 of CON-04, with `oth` at step 4.
     *
     * @return array{Algorithm, array<string>|null, string|null}
     */
    private static function declaredUsage(Jwk $members, ?string $requested, string $type): array
    {
        $operations = self::operations($members);
        $declared = $members->optionalString('alg');
        $kid = $members->optionalString('kid');
        self::checkUsage($members, $operations, $type);

        return [self::bind($declared, $requested, $type), $operations, $kid];
    }

    /**
     * @return array<string>|null
     */
    private static function operations(Jwk $members): ?array
    {
        if (!$members->has('key_ops')) {
            return null;
        }

        $operations = $members->value('key_ops');
        if (!\is_array($operations) || $operations !== array_filter($operations, \is_string(...)) || $operations !== array_unique($operations)) {
            throw new RefusalException(RefusalReason::MalformedKey, 'The key operations are not an array of distinct strings.');
        }

        /** @var array<string> $operations */
        return $operations;
    }

    /**
     * @param array<string>|null $operations
     */
    private static function checkUsage(Jwk $members, ?array $operations, string $type): void
    {
        if ($type === 'RSA' && $members->has('oth')) {
            throw new RefusalException(RefusalReason::UnsupportedKey, 'Keys of more than two primes are not supported.');
        }

        if ($members->has('use') && $members->value('use') !== 'sig') {
            throw new RefusalException(RefusalReason::UnsupportedKey, 'The key is not meant for signatures.');
        }

        if (array_diff($operations ?? [], self::OPERATIONS) !== []) {
            throw new RefusalException(RefusalReason::UnsupportedKey, 'The key operations are not supported.');
        }
    }

    private static function bind(?string $declared, ?string $requested, string $type): Algorithm
    {
        $name = $declared ?? $requested ?? throw new RefusalException(RefusalReason::AlgorithmRequired, 'The key has no algorithm.');
        $algorithm = self::supported($name);
        if ($requested !== null && self::supported($requested) !== $algorithm || $algorithm->keyType() !== $type) {
            throw new RefusalException(RefusalReason::KeyAlgorithmMismatch, 'The algorithm does not match the key.');
        }

        return $algorithm;
    }

    private static function supported(string $name): Algorithm
    {
        return Algorithm::tryFrom($name) ?? throw new RefusalException(RefusalReason::UnsupportedAlgorithm, 'The algorithm is not supported.');
    }

    /**
     * An asymmetric signature is verified with the public key before it is returned (INV-41, DEC-27): a failure of
     * `openssl_sign` and a signature that does not verify are the same refusal, the first one being unreachable alone.
     */
    private function signedWithOpenSsl(string $signingInput, \OpenSSLAsymmetricKey $privateKey): string
    {
        $signature = openssl_sign($signingInput, $written, $privateKey, \OPENSSL_ALGO_SHA256) ? $written : null;
        if (!\is_string($signature) || !$this->verifiedWithOpenSsl($signingInput, $signature)) {
            throw new RefusalException(RefusalReason::InvalidKey, 'The key produces a signature that does not verify.');
        }

        return $signature;
    }

    /**
     * Any other result of `openssl_verify` than 1, an error included, is a mismatch (CON-04). Unlike `verify`, it
     * ignores `key_ops`: the check of a signature just produced is not a use of the key.
     */
    private function verifiedWithOpenSsl(string $signingInput, string $signature): bool
    {
        return $this->publicKey !== null && openssl_verify($signingInput, $signature, $this->publicKey, \OPENSSL_ALGO_SHA256) === 1;
    }

    private function hmac(string $signingInput): string
    {
        return hash_hmac('sha256', $signingInput, $this->secret, true);
    }

    private function allows(string $operation): bool
    {
        return $this->operations === null || \in_array($operation, $this->operations, true);
    }
}
