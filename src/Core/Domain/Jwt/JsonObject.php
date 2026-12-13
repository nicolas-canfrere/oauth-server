<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * A JSON object in UTF-8, read without the array mode of `json_decode`: a nested JSON object is a `\stdClass` and a
 * nested JSON array a list, where the array mode makes an array of both and takes `{"0":"b"}` for a list. Every check
 * of a key, a header or claims reads its values here. Of a duplicated name, `json_decode` keeps the last value.
 */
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
     * @return array<mixed> the value of each member, by name
     */
    public function members(): array
    {
        return $this->members;
    }

    /**
     * The whole object in array mode: the form given to the caller, never the one a check reads.
     *
     * @return array<mixed>
     */
    public function toArray(): array
    {
        /** @var array<mixed> $array */
        $array = json_decode($this->json, true);

        return $array;
    }
}
