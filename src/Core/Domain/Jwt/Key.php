<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

final class Key
{
    private const int MINIMUM_SECRET_LENGTH = 32;

    private const string CURVE = 'P-256';

    private const string OPENSSL_CURVE = 'prime256v1';

    private const int MINIMUM_MODULUS_BITS = 2048;

    private const array RSA_PRIME_MEMBERS = ['p', 'q', 'dp', 'dq', 'qi'];

    private const array RSA_PRIVATE_COMPONENTS = ['d' => 'd', 'p' => 'p', 'q' => 'q', 'dp' => 'dmp1', 'dq' => 'dmq1', 'qi' => 'iqmp'];

    private const array OPERATIONS = ['sign', 'verify'];

    /**
     * @param array<string>|null    $operations
     * @param string|null           $kid           the `kid` of the JWK, or null when it has none
     * @param SignerInterface|null  $signer        what signs for this key, null for a public key
     * @param array<string, string> $publicMembers
     */
    private function __construct(
        private readonly Algorithm $algorithm,
        private readonly ?array $operations,
        private readonly ?string $kid,
        private readonly VerifierInterface $verifier,
        private readonly ?SignerInterface $signer,
        private readonly array $publicMembers = [],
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

    public function kid(): ?string
    {
        return $this->kid;
    }

    public function publicJwk(): string
    {
        if ($this->publicMembers === []) {
            throw new RefusalException(RefusalReason::NoPublicForm, 'A symmetric key has no public form.');
        }

        return json_encode([
            'kty' => $this->algorithm->keyType(),
            'use' => 'sig',
            'alg' => $this->algorithm->value,
            ...($this->kid === null ? [] : ['kid' => $this->kid]),
            ...$this->publicMembers,
        ], \JSON_THROW_ON_ERROR);
    }

    /**
     * The RFC 7638 thumbprint: SHA-256 of the required members only, in lexicographic order, without white space.
     */
    public function thumbprint(): string
    {
        $members = $this->publicMembers;
        $hashed = match ($this->algorithm->keyType()) {
            'RSA' => \sprintf('{"e":"%s","kty":"RSA","n":"%s"}', $members['e'], $members['n']),
            'EC' => \sprintf('{"crv":"%s","kty":"EC","x":"%s","y":"%s"}', $members['crv'], $members['x'], $members['y']),
            default => throw new RefusalException(RefusalReason::NoPublicForm, 'A symmetric key has no thumbprint.'),
        };

        return Base64Url::encode(hash('sha256', $hashed, true));
    }

    public function canSign(): bool
    {
        return $this->signer !== null && $this->allows('sign');
    }

    public function canVerify(): bool
    {
        return $this->allows('verify');
    }

    public function assertCanSign(): void
    {
        $this->signer();
    }

    public function assertCanVerify(): void
    {
        if (!$this->canVerify()) {
            throw new RefusalException(RefusalReason::KeyCannotVerify, 'The key cannot verify.');
        }
    }

    /**
     * @return string the raw bytes of the signature
     */
    public function sign(string $signingInput): string
    {
        return $this->signer()->sign($signingInput);
    }

    public function verify(string $signingInput, string $signature): bool
    {
        $this->assertCanVerify();

        return $this->verifier->verify($signingInput, $signature);
    }

    private static function fromOctJwk(Jwk $jwk, ?string $requested): self
    {
        $bytes = $jwk->bytes('k');
        [$algorithm, $operations, $kid] = self::declaredUsage($jwk, $requested, 'oct');
        if (\strlen($bytes) < self::MINIMUM_SECRET_LENGTH) {
            throw new RefusalException(RefusalReason::WeakKey, 'The key is too short.');
        }

        $secret = new HmacSecret($bytes);

        return new self($algorithm, $operations, $kid, $secret, $secret);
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
        $publicKey = new OpenSslPublicKey(self::acceptedByOpenSsl(openssl_pkey_get_public($pem)));
        $privateKey = $private ? new OpenSslPrivateKey(self::acceptedByOpenSsl(openssl_pkey_new(['rsa' => $components])), $publicKey) : null;

        $publicMembers = ['n' => $jwk->string('n'), 'e' => $jwk->string('e')];

        return new self($algorithm, $operations, $kid, $publicKey, $privateKey, $publicMembers);
    }

    private static function checkRsaPrimes(Jwk $jwk, bool $private): void
    {
        $present = \count(array_filter(self::RSA_PRIME_MEMBERS, $jwk->has(...)));
        if ($present > 0 && ($present < \count(self::RSA_PRIME_MEMBERS) || !$private)) {
            throw new RefusalException(RefusalReason::MalformedKey, 'The private members of the key are incomplete.');
        }
    }

    private static function rsaInteger(Jwk $jwk, string $name): string
    {
        $bytes = $jwk->bytes($name);
        if (str_starts_with($bytes, "\x00")) {
            throw new RefusalException(RefusalReason::MalformedKey, 'An integer of the key starts with a zero byte.');
        }

        return $bytes;
    }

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

        $jwk->string('crv');
        $x = self::coordinate($jwk, 'x');
        $y = self::coordinate($jwk, 'y');
        $d = $jwk->has('d') ? self::coordinate($jwk, 'd') : null;
        [$algorithm, $operations, $kid] = self::declaredUsage($jwk, $requested, 'EC');
        // Built from x and y even for a private key: OpenSSL accepts a d that does not match the point.
        $point = self::ecKey(['x' => $x, 'y' => $y]);
        $publicKey = new OpenSslPublicKey($point);
        $privateKey = $d === null ? null : new EcdsaPrivateKey(new OpenSslPrivateKey(self::ecPrivateKey($point, $d), $publicKey));

        $publicMembers = ['crv' => self::CURVE, 'x' => $jwk->string('x'), 'y' => $jwk->string('y')];

        return new self($algorithm, $operations, $kid, new EcdsaPublicKey($publicKey), $privateKey, $publicMembers);
    }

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
     * @param array<string, string> $components
     */
    private static function ecKey(array $components): \OpenSSLAsymmetricKey
    {
        return self::acceptedByOpenSsl(openssl_pkey_new(['ec' => ['curve_name' => self::OPENSSL_CURVE, ...$components]]));
    }

    private static function coordinate(Jwk $jwk, string $name): string
    {
        $bytes = $jwk->bytes($name);
        if (\strlen($bytes) !== Der::P256_INTEGER_LENGTH) {
            throw new RefusalException(RefusalReason::MalformedKey, 'A member of the key does not have the length of the curve.');
        }

        return $bytes;
    }

    /**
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

    private function signer(): SignerInterface
    {
        if ($this->signer === null || !$this->allows('sign')) {
            throw new RefusalException(RefusalReason::KeyCannotSign, 'The key cannot sign.');
        }

        return $this->signer;
    }

    private function allows(string $operation): bool
    {
        return $this->operations === null || \in_array($operation, $this->operations, true);
    }
}
