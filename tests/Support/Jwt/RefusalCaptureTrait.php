<?php

declare(strict_types=1);

namespace App\Tests\Support\Jwt;

use App\Core\Domain\Jwt\RefusalException;

/**
 * Catches a refusal so that the test compares its reason, never its message.
 */
trait RefusalCaptureTrait
{
    private static function captureRefusal(callable $action): RefusalException
    {
        try {
            $action();
        } catch (RefusalException $refusal) {
            return $refusal;
        }

        self::fail('A refusal was expected, but none was raised.');
    }
}
