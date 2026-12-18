<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

final readonly class JwkSet
{
    /**
     * @param array<Key> $keys
     */
    private function __construct(private array $keys) {}

    public static function fromJson(string $json): self
    {
        $elements = JsonObject::fromJson($json)?->value('keys');
        if (!\is_array($elements)) {
            throw new RefusalException(RefusalReason::MalformedKeySet, 'The key set is not a JSON object with an array of keys.');
        }

        return new self(array_filter(array_map(self::keptKey(...), $elements)));
    }

    /**
     * @param list<string> $publicJwks
     */
    public static function write(array $publicJwks): string
    {
        return '{"keys":[' . implode(',', $publicJwks) . ']}';
    }

    public function key(string $kid): Key
    {
        $designated = array_filter($this->keys, static fn(Key $key): bool => $key->kid() === $kid);
        if ($designated === []) {
            throw new RefusalException(RefusalReason::UnknownKeyId, 'No key of the set has the key identifier of the token.');
        }

        if (\count($designated) > 1) {
            throw new RefusalException(RefusalReason::AmbiguousKeyId, 'Several keys of the set have the key identifier of the token.');
        }

        return reset($designated);
    }

    /**
     * A number beyond the range of a float was read as infinite, which `json_encode` cannot write: the partial output
     * writes it 0, and no member of a key is a number.
     */
    private static function keptKey(mixed $element): ?Key
    {
        try {
            $key = Key::fromJwk(json_encode($element, \JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '', null);
        } catch (RefusalException) {
            return null;
        }

        return $key->algorithm()->keyType() === 'oct' ? null : $key;
    }
}
