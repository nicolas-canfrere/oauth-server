<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

final class Json
{
    /**
     * Decodes the members of a JSON object, in array mode, or returns null when the text is not a JSON object in
     * UTF-8. The array mode decodes `{}` and `[]` alike: whether the text is an object is checked by `object()`.
     * Of a duplicated name, `json_decode` keeps the last value (DEC-03).
     *
     * @return array<mixed>|null
     */
    public static function members(string $json): ?array
    {
        if (self::object($json) === null) {
            return null;
        }

        /** @var array<mixed> $members */
        $members = json_decode($json, true);

        return $members;
    }

    /**
     * Decodes a JSON object without the array mode, or returns null when the text is not a JSON object in UTF-8. A
     * nested JSON object stays a `\stdClass` and a nested JSON array is a list: the two are never confused.
     */
    public static function object(string $json): ?\stdClass
    {
        $decoded = json_decode($json);

        return $decoded instanceof \stdClass ? $decoded : null;
    }
}
