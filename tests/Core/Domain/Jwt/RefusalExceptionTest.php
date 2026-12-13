<?php

declare(strict_types=1);

namespace App\Tests\Core\Domain\Jwt;

use App\Core\Domain\Jwt\RefusalException;
use App\Core\Domain\Jwt\RefusalReason;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RefusalExceptionTest extends TestCase
{
    #[Test]
    public function it_should_carry_its_reason_and_its_message(): void
    {
        // WHEN
        $refusal = new RefusalException(RefusalReason::WeakKey, 'The key is too short.');

        // THEN
        self::assertSame(RefusalReason::WeakKey, $refusal->reason);
        self::assertSame('The key is too short.', $refusal->getMessage());
    }
}
