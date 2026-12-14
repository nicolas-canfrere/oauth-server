<?php

declare(strict_types=1);

namespace App\Core\Application\Keys;

final readonly class GenerateKeyCommand
{
    public function __construct(
        public string $algorithm,
    ) {}
}
