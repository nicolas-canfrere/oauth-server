<?php

declare(strict_types=1);

namespace App\Tests\Support\Jwt;

use App\Core\Application\Jwt\JwtRefusedException;
use App\Core\Domain\Jwt\RefusalException;

/**
 * Catches a refusal so that the test compares its reason, never its message.
 */
trait RefusalCaptureTrait
{
    private static function captureRefusal(callable $action): RefusalException
    {
        return self::captureRefusalOf($action, RefusalException::class);
    }

    private static function captureJwtRefusal(callable $action): JwtRefusedException
    {
        return self::captureRefusalOf($action, JwtRefusedException::class);
    }

    /**
     * Any other exception goes through: the test fails on it.
     *
     * @template T of \Throwable
     *
     * @param class-string<T> $refusalClass
     *
     * @return T
     */
    private static function captureRefusalOf(callable $action, string $refusalClass): \Throwable
    {
        try {
            $action();
        } catch (\Throwable $thrown) {
            if (!$thrown instanceof $refusalClass) {
                throw $thrown;
            }

            return $thrown;
        }

        self::fail('A refusal was expected, but none was raised.');
    }
}
