<?php

declare(strict_types=1);

namespace App\Core\Application\Keys;

/**
 * The JWK Set that the server publishes, and the number of seconds for which a reader may keep it.
 */
final readonly class PublishedJwkSet
{
    public function __construct(
        public string $json,
        public int $maxAge,
    ) {}
}
