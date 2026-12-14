<?php

declare(strict_types=1);

namespace App\Core\Domain\Keys;

/**
 * The outcome of an activation and, when it retired the active key of the same algorithm, that key as it now is.
 */
final readonly class ActivationResult
{
    public function __construct(
        public ActivationOutcome $outcome,
        public ?ServerKey $retired,
    ) {}
}
