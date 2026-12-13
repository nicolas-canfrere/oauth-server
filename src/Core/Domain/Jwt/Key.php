<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * A key bound to exactly one algorithm, loaded from a JWK whose checks apply in a fixed order: the first one that fails
 * gives the reason of the refusal.
 */
final class Key
{
    private const int MINIMUM_SECRET_LENGTH = 32;

    private const string CURVE = 'P-256';

    private const string OPENSSL_CURVE = 'prime256v1';

    private const int COORDINATE_LENGTH = 32;

    // R then S, each on the length of a coordinate.
    private const int ECDSA_SIGNATURE_LENGTH = 2 * self::COORDINATE_LENGTH;

    private const int MINIMUM_MODULUS_BITS = 2048;

    // The members of an RSA JWK that come all together or not at all.
    private const array RSA_PRIME_MEMBERS = ['p', 'q', 'dp', 'dq', 'qi'];

    // The private members of an RSA JWK, and the name OpenSSL gives to each.
    private const array RSA_PRIVATE_COMPONENTS = ['d' => 'd', 'p' => 'p', 'q' => 'q', 'dp' => 'dmp1', 'dq' => 'dmq1', 'qi' => 'iqmp'];

    private const array OPERATIONS = ['sign', 'verify'];

    /**
     * @param array<string>|null         $operations    the `key_ops` of the JWK, or null when it has none
     * @param string|null                $kid           the `kid` of the JWK, or null when it has none
     * @param bool                       $private       true for an `oct` key, and for an asymmetric key whose JWK has `d`
     * @param string                     $secret        the `k` of an `oct` key, empty for an asymmetric key
     * @param array<string, string>      $publicMembers the members of the public form that follow `kid`, as the JWK
     *                                                  writes them, empty for an `oct` key
     * @param \OpenSSLAsymmetricKey|null $publicKey     the public part of an asymmetric key, null for an `oct` key
     * @param \OpenSSLAsymmetricKey|null $privateKey    the private part of an asymmetric key, null for a public key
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
     * The public form of an asymmetric key: JSON text without white space, members in this order.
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

        return $this->jwsSignature($this->signedWithOpenSsl($signingInput, $this->privateKey));
    }

    public function verify(string $signingInput, string $signature): bool
    {
        if (!$this->canVerify()) {
            throw new RefusalException(RefusalReason::KeyCannotVerify, 'The key cannot verify.');
        }

        if ($this->publicKey === null) {
            // Constant-time comparison (RFC 7518, section 3.2): never `===`.
            return hash_equals($this->hmac($signingInput), $signature);
        }

        $openSslSignature = $this->openSslSignature($signature);

        return $openSslSignature !== null && $this->verifiedWithOpenSsl($signingInput, $openSslSignature);
    }

    private static function fromOctJwk(Jwk $jwk, ?string $requested): self
    {
        $secret = $jwk->bytes('k');
        [$algorithm, $operations, $kid] = self::declaredUsage($jwk, $requested, 'oct');
        if (\strlen($secret) < self::MINIMUM_SECRET_LENGTH) {
            throw new RefusalException(RefusalReason::WeakKey, 'The key is too short.');
        }

        return new self($algorithm, $operations, $kid, true, $secret);
    }

    private static function fromRsaJwk(Jwk $jwk, ?string $requested): self
    {
        $public = ['n' => self::rsaInteger($jwk, 'n'), 'e' => self::rsaInteger($jwk, 'e')];
        $components = $public;
        foreach (self::RSA_PRIVATE_COMPONENTS as $member => $component) {
            if ($jwk->has($member)) {
                $components[$component] = self::rsaInteger($jwk, $member);
            }
        }

        $private = $jwk->has('d');
        self::checkRsaPrimes($jwk, $private);
        [$algorithm, $operations, $kid] = self::declaredUsage($jwk, $requested, 'RSA');
        if (self::bitLength($public['n']) < self::MINIMUM_MODULUS_BITS) {
            throw new RefusalException(RefusalReason::WeakKey, 'The modulus of the key is too short.');
        }

        // Built from n and e even for a private key: `openssl_verify` refuses a private RSA key built from its members.
        $pem = \sprintf("-----BEGIN PUBLIC KEY-----\n%s\n-----END PUBLIC KEY-----", base64_encode(Der::rsaSubjectPublicKeyInfo($public['n'], $public['e'])));
        $publicKey = self::acceptedByOpenSsl(openssl_pkey_get_public($pem));
        // OpenSSL refuses no RSA key built from its members, even a wrong one: the signature checks it.
        $privateKey = $private ? self::acceptedByOpenSsl(openssl_pkey_new(['rsa' => $components])) : null;

        $publicMembers = ['n' => $jwk->string('n'), 'e' => $jwk->string('e')];

        return new self($algorithm, $operations, $kid, $private, '', $publicMembers, $publicKey, $privateKey);
    }

    /**
     * The prime factors and their exponents come all together, and only with `d`.
     */
    private static function checkRsaPrimes(Jwk $jwk, bool $private): void
    {
        $present = \count(array_filter(self::RSA_PRIME_MEMBERS, $jwk->has(...)));
        if ($present > 0 && ($present < \count(self::RSA_PRIME_MEMBERS) || !$private)) {
            throw new RefusalException(RefusalReason::MalformedKey, 'The private members of the key are incomplete.');
        }
    }

    /**
     * An RSA integer is written in the fewest bytes: a leading zero byte is refused.
     */
    private static function rsaInteger(Jwk $jwk, string $name): string
    {
        $bytes = $jwk->bytes($name);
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

    private static function fromEcJwk(Jwk $jwk, ?string $requested): self
    {
        $curve = $jwk->value('crv');
        if (\is_string($curve) && $curve !== self::CURVE) {
            throw new RefusalException(RefusalReason::UnsupportedKey, 'The curve of the key is not supported.');
        }

        // Only refuses a `crv` that is absent or not a string: a string other than `P-256` is refused above.
        $jwk->string('crv');
        $x = self::coordinate($jwk, 'x');
        $y = self::coordinate($jwk, 'y');
        $d = $jwk->has('d') ? self::coordinate($jwk, 'd') : null;
        [$algorithm, $operations, $kid] = self::declaredUsage($jwk, $requested, 'EC');
        // Built from x and y even for a private key: OpenSSL accepts a d that does not match the point.
        $publicKey = self::ecKey(['x' => $x, 'y' => $y]);
        $privateKey = $d === null ? null : self::ecPrivateKey($publicKey, $d);

        $publicMembers = ['crv' => self::CURVE, 'x' => $jwk->string('x'), 'y' => $jwk->string('y')];

        return new self($algorithm, $operations, $kid, $d !== null, '', $publicMembers, $publicKey, $privateKey);
    }

    /**
     * Refuses a `d` whose public point is not the one of `x` and `y`.
     */
    private static function ecPrivateKey(\OpenSSLAsymmetricKey $publicKey, string $d): \OpenSSLAsymmetricKey
    {
        $privateKey = self::ecKey(['d' => $d]);
        // The PEM, not the x and y of the details: OpenSSL strips their leading zero bytes.
        if (self::acceptedByOpenSsl(openssl_pkey_get_details($privateKey))['key'] !== self::acceptedByOpenSsl(openssl_pkey_get_details($publicKey))['key']) {
            throw new RefusalException(RefusalReason::InvalidKey, 'The private key does not match the public point.');
        }

        return $privateKey;
    }

    /**
     * @param array<string, string> $components the members of the key on the curve, as OpenSSL names them
     */
    private static function ecKey(array $components): \OpenSSLAsymmetricKey
    {
        return self::acceptedByOpenSsl(openssl_pkey_new(['ec' => ['curve_name' => self::OPENSSL_CURVE, ...$components]]));
    }

    private static function coordinate(Jwk $jwk, string $name): string
    {
        $bytes = $jwk->bytes($name);
        if (\strlen($bytes) !== self::COORDINATE_LENGTH) {
            throw new RefusalException(RefusalReason::MalformedKey, 'A member of the key does not have the length of the curve.');
        }

        return $bytes;
    }

    /**
     * The result of an OpenSSL call, or the refusal `invalid_key` when OpenSSL returns false.
     *
     * @template T
     *
     * @param T|false $result
     *
     * @return T
     */
    private static function acceptedByOpenSsl(mixed $result): mixed
    {
        return $result === false ? throw new RefusalException(RefusalReason::InvalidKey, 'OpenSSL refuses the key.') : $result;
    }

    /**
     * The checks shared by every key type, in this order: `key_ops`, `alg` and `kid` are well formed, then `oth`, `use`
     * and `key_ops` are supported, then the algorithm is given, supported and bound to the key type.
     *
     * @return array{Algorithm, array<string>|null, string|null}
     */
    private static function declaredUsage(Jwk $jwk, ?string $requested, string $type): array
    {
        $operations = self::operations($jwk);
        $declared = $jwk->optionalString('alg');
        $kid = $jwk->optionalString('kid');
        self::checkUsage($jwk, $operations, $type);

        return [self::bind($declared, $requested, $type), $operations, $kid];
    }

    /**
     * @return array<string>|null
     */
    private static function operations(Jwk $jwk): ?array
    {
        if (!$jwk->has('key_ops')) {
            return null;
        }

        $operations = $jwk->value('key_ops');
        if (!\is_array($operations) || $operations !== array_filter($operations, \is_string(...)) || $operations !== array_unique($operations)) {
            throw new RefusalException(RefusalReason::MalformedKey, 'The key operations are not an array of distinct strings.');
        }

        /** @var array<string> $operations */
        return $operations;
    }

    /**
     * @param array<string>|null $operations
     */
    private static function checkUsage(Jwk $jwk, ?array $operations, string $type): void
    {
        if ($type === 'RSA' && $jwk->has('oth')) {
            throw new RefusalException(RefusalReason::UnsupportedKey, 'Keys of more than two primes are not supported.');
        }

        if ($jwk->has('use') && $jwk->value('use') !== 'sig') {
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
        if (($requested !== null && self::supported($requested) !== $algorithm) || $algorithm->keyType() !== $type) {
            throw new RefusalException(RefusalReason::KeyAlgorithmMismatch, 'The algorithm does not match the key.');
        }

        return $algorithm;
    }

    private static function supported(string $name): Algorithm
    {
        return Algorithm::tryFrom($name) ?? throw new RefusalException(RefusalReason::UnsupportedAlgorithm, 'The algorithm is not supported.');
    }

    /**
     * An asymmetric signature is verified with the public key before it is returned: a failure of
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
     * Any other result of `openssl_verify` than 1, an error included, is a mismatch. Unlike `verify`, it
     * ignores `key_ops`: the check of a signature just produced is not a use of the key.
     */
    private function verifiedWithOpenSsl(string $signingInput, string $signature): bool
    {
        return $this->publicKey !== null && openssl_verify($signingInput, $signature, $this->publicKey, \OPENSSL_ALGO_SHA256) === 1;
    }

    /**
     * The signature of JWS from the one that `openssl_sign` writes: R‖S rather than DER for `ES256`.
     */
    private function jwsSignature(string $openSslSignature): string
    {
        return $this->algorithm === Algorithm::ES256 ? Der::ecdsaSignatureToRaw($openSslSignature) : $openSslSignature;
    }

    /**
     * The signature that `openssl_verify` reads from the one of JWS, or null for an `ES256` signature that is not
     * 64 bytes long. The length is checked before the conversion: `Der::integer()` would drop a leading
     * zero byte of S in a longer signature, which could then verify.
     */
    private function openSslSignature(string $jwsSignature): ?string
    {
        if ($this->algorithm !== Algorithm::ES256) {
            return $jwsSignature;
        }

        return \strlen($jwsSignature) === self::ECDSA_SIGNATURE_LENGTH ? Der::rawToEcdsaSignature($jwsSignature) : null;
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
