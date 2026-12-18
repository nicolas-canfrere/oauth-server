<?php

declare(strict_types=1);

namespace App\Core\Application\Keys;

final readonly class ListedKey
{
    public function __construct(
        public string $kid,
        public string $algorithm,
        public string $state,
        public ?int $nextTransitionAt,
    ) {}
}
