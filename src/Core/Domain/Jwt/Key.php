<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * A key bound to exactly one algorithm (INV-01), loaded from a JWK with the checks of CON-04 in their order.
 */
final class Key
{
    private const int MINIMUM_SECRET_LENGTH = 32;

    private const array OPERATIONS = ['sign', 'verify'];

    /**
     * @param array<string>|null $operations the `key_ops` of the JWK, or null when it has none
     */
    private function __construct(
        private readonly Algorithm $algorithm,
        private readonly string $secret,
        private readonly ?array $operations,
    ) {}

    public static function fromJwk(string $jwk, ?string $algorithm): self
    {
        $members = Jwk::fromJson($jwk);
        $type = $members->string('kty');
        if ($type !== 'oct') {
            throw new RefusalException(RefusalReason::UnsupportedKey, 'The key type is not supported.');
        }

        $secret = $members->bytes('k');
        $operations = self::operations($members);
        $declared = $members->optionalString('alg');
        // Only checked for now (INV-04): the public form of the key is the first to need its value.
        $members->optionalString('kid');
        self::checkUsage($members, $operations);
        $bound = self::bind($declared, $algorithm, $type);
        if (\strlen($secret) < self::MINIMUM_SECRET_LENGTH) {
            throw new RefusalException(RefusalReason::WeakKey, 'The key is too short.');
        }

        return new self($bound, $secret, $operations);
    }

    public function algorithm(): Algorithm
    {
        return $this->algorithm;
    }

    public function canSign(): bool
    {
        return $this->allows('sign');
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

        return $this->hmac($signingInput);
    }

    public function verify(string $signingInput, string $signature): bool
    {
        if (!$this->canVerify()) {
            throw new RefusalException(RefusalReason::KeyCannotVerify, 'The key cannot verify.');
        }

        // Constant-time comparison (RFC7518-3.2-2, DEC-24): never `===`.
        return hash_equals($this->hmac($signingInput), $signature);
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
    private static function checkUsage(Jwk $members, ?array $operations): void
    {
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

    private function hmac(string $signingInput): string
    {
        return hash_hmac('sha256', $signingInput, $this->secret, true);
    }

    private function allows(string $operation): bool
    {
        return $this->operations === null || \in_array($operation, $this->operations, true);
    }
}
