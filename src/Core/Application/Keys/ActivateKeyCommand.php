<?php

declare(strict_types=1);

namespace App\Core\Application\Keys;

final readonly class ActivateKeyCommand
{
    public function __construct(
        public string $kid,
        public bool $force,
    ) {}
}
