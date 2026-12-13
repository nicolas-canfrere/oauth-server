<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * Typed reading of the members of a JWK. A member that is missing or of the wrong type is a `malformed_key` refusal;
 * an unknown member is never read.
 */
final readonly class Jwk
{
    private function __construct(private JsonObject $members) {}

    public static function fromJson(string $json): self
    {
        return new self(JsonObject::fromJson($json) ?? throw self::malformed('The key is not a JSON object.'));
    }

    public function has(string $name): bool
    {
        return $this->members->has($name);
    }

    public function value(string $name): mixed
    {
        return $this->members->value($name);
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
