<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * Typed reading of the members of a JWK (CON-05). A member that is missing or of the wrong type is a
 * `malformed_key` refusal; an unknown member is never read (INV-12).
 */
final readonly class Jwk
{
    /**
     * @param array<mixed> $members
     */
    private function __construct(private array $members) {}

    public static function fromJson(string $json): self
    {
        $object = Json::object($json);
        if ($object === null) {
            throw self::malformed('The key is not a JSON object.');
        }

        // Only the first level becomes an array: a nested JSON object stays a \stdClass, never an array (INV-11).
        return new self(get_object_vars($object));
    }

    public function has(string $name): bool
    {
        return \array_key_exists($name, $this->members);
    }

    public function value(string $name): mixed
    {
        return $this->members[$name] ?? null;
    }

    public function string(string $name): string
    {
        $value = $this->value($name);
        if (!\is_string($value)) {
            throw self::malformed('A member of the key is missing or is not a string.');
        }

        return $value;
    }

    public function optionalString(string $name): ?string
    {
        return $this->has($name) ? $this->string($name) : null;
    }

    public function bytes(string $name): string
    {
        return Base64Url::decode($this->string($name)) ?? throw self::malformed('A member of the key is not strict base64url.');
    }

    private static function malformed(string $message): RefusalException
    {
        return new RefusalException(RefusalReason::MalformedKey, $message);
    }
}
