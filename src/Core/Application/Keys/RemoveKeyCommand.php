<?php

declare(strict_types=1);

namespace App\Core\Application\Keys;

final readonly class RemoveKeyCommand
{
    public function __construct(
        public string $kid,
    ) {}
}
