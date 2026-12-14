<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * A JWK Set read from a text (RFC 7517, section 5): only its `keys` member is read, and of its elements only the
 * asymmetric keys that load without an algorithm of the caller are kept. The `kid` of a token designates one of them.
 * A JWK Set is also written from public forms.
 */
final readonly class JwkSet
{
    /**
     * @param array<Key> $keys the kept keys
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
     * Writes the JWK Set of the public forms, in their order and without a space. The public forms are joined as they
     * are, never decoded again, so that each element is the text that was given.
     *
     * @param list<string> $publicJwks
     */
    public static function write(array $publicJwks): string
    {
        return '{"keys":[' . implode(',', $publicJwks) . ']}';
    }

    /**
     * Refuses a `kid` that no kept key has, character for character, and a `kid` that several kept keys have: the
     * order of the keys means nothing, so none of them is chosen.
     */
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
     * An element is loaded from its own JSON text, written again. A number beyond the range of a float was read as
     * infinite, which `json_encode` cannot write: the partial output writes it 0, and no member of a key is a number.
     * Text that came out of `json_decode` is never too deep to be written again, so the empty text never replaces it. An element that
     * is not a JSON object, that does not load or that is a secret key is ignored.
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
