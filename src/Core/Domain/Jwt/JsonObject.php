<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

final readonly class JsonObject
{
    /**
     * @param array<mixed> $members
     */
    private function __construct(
        private string $json,
        private array $members,
    ) {}

    /**
     * @return self|null null when the text is not a JSON object in UTF-8
     */
    public static function fromJson(string $json): ?self
    {
        $decoded = json_decode($json);

        return $decoded instanceof \stdClass ? new self($json, get_object_vars($decoded)) : null;
    }

    public function has(string $name): bool
    {
        return \array_key_exists($name, $this->members);
    }

    public function value(string $name): mixed
    {
        return $this->members[$name] ?? null;
    }

    /**
     * @return array<mixed>
     */
    public function members(): array
    {
        return $this->members;
    }

    /**
     * @return array<mixed>
     */
    public function toArray(): array
    {
        /** @var array<mixed> $array */
        $array = json_decode($this->json, true);

        return $array;
    }
}
