<?php

declare(strict_types=1);

namespace App\Core\Domain\Keys;

final readonly class ActivationResult
{
    public function __construct(
        public ActivationOutcome $outcome,
        public ?ServerKey $retired,
    ) {}
}
