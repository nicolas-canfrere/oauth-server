<?php

declare(strict_types=1);

namespace App\Core\Domain\Keys;

use App\Core\Domain\Jwt\RefusalException;
use App\Core\Domain\Jwt\RefusalReason;

/**
 * A delay of the key lifecycle, in seconds, read from the settings at the time of the operation.
 */
final readonly class Delay
{
    public function __construct(
        public int $seconds,
    ) {
        if ($seconds < 0) {
            throw new RefusalException(RefusalReason::InvalidConfiguration, 'A key delay is negative.');
        }
    }
}
