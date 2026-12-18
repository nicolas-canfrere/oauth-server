<?php

declare(strict_types=1);

namespace App\Core\Application\Keys;

final readonly class PublishedJwkSet
{
    public function __construct(
        public string $json,
        public int $maxAge,
    ) {}
}
