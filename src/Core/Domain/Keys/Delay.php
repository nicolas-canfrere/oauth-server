<?php

declare(strict_types=1);

namespace App\Core\Domain\Keys;

use App\Core\Domain\Jwt\RefusalException;
use App\Core\Domain\Jwt\RefusalReason;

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
