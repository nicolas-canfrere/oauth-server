<?php

declare(strict_types=1);

namespace App\Tests\Core\Domain\Clients;

use App\Core\Domain\Clients\AuthenticationFailureCounterInterface;
use App\Core\Domain\Jwt\Base64Url;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

abstract class AbstractAuthenticationFailureCounterTestCase extends KernelTestCase
{
    protected const int T0 = 1797586200;

    protected const string IP_ADDRESS = '192.0.2.1';

    #[Test]
    public function it_should_not_block_a_couple_without_a_failure(): void
    {
        // GIVEN
        $counter = $this->createCounter();

        // WHEN
        $blocked = $counter->isBlocked(self::freshClientId(), self::IP_ADDRESS, self::T0);

        // THEN
        self::assertFalse($blocked);
    }

    #[Test]
    public function it_should_block_a_couple_at_the_tenth_failure(): void
    {
        // GIVEN
        $counter = $this->createCounter();
        $clientId = self::freshClientId();
        self::recordFailures($counter, $clientId, self::IP_ADDRESS, 9, self::T0);
        $blockedAtNine = $counter->isBlocked($clientId, self::IP_ADDRESS, self::T0);

        // WHEN
        $counter->recordFailure($clientId, self::IP_ADDRESS, self::T0);
        $blockedAtTen = $counter->isBlocked($clientId, self::IP_ADDRESS, self::T0);

        // THEN
        self::assertFalse($blockedAtNine);
        self::assertTrue($blockedAtTen);
    }

    #[Test]
    public function it_should_block_a_couple_until_the_end_of_its_window(): void
    {
        // GIVEN
        $counter = $this->createCounter();
        $clientId = self::freshClientId();
        self::recordFailures($counter, $clientId, self::IP_ADDRESS, 10, self::T0);

        // WHEN
        $blockedBeforeTheEnd = $counter->isBlocked($clientId, self::IP_ADDRESS, self::T0 + 299);
        $blockedAtTheEnd = $counter->isBlocked($clientId, self::IP_ADDRESS, self::T0 + 300);

        // THEN
        self::assertTrue($blockedBeforeTheEnd);
        self::assertFalse($blockedAtTheEnd);
    }

    #[Test]
    public function it_should_not_move_the_end_of_the_window_with_a_later_failure(): void
    {
        // GIVEN
        $counter = $this->createCounter();
        $clientId = self::freshClientId();
        $counter->recordFailure($clientId, self::IP_ADDRESS, self::T0);
        self::recordFailures($counter, $clientId, self::IP_ADDRESS, 9, self::T0 + 100);

        // WHEN
        $blockedBeforeTheEnd = $counter->isBlocked($clientId, self::IP_ADDRESS, self::T0 + 299);
        $blockedAtTheEnd = $counter->isBlocked($clientId, self::IP_ADDRESS, self::T0 + 300);

        // THEN
        self::assertTrue($blockedBeforeTheEnd);
        self::assertFalse($blockedAtTheEnd);
    }

    #[Test]
    public function it_should_open_a_new_window_with_the_first_failure_after_the_end(): void
    {
        // GIVEN
        $counter = $this->createCounter();
        $clientId = self::freshClientId();
        self::recordFailures($counter, $clientId, self::IP_ADDRESS, 10, self::T0);
        $counter->recordFailure($clientId, self::IP_ADDRESS, self::T0 + 300);
        $blockedAtTheFirst = $counter->isBlocked($clientId, self::IP_ADDRESS, self::T0 + 300);
        self::recordFailures($counter, $clientId, self::IP_ADDRESS, 8, self::T0 + 300);
        $blockedAtTheNinth = $counter->isBlocked($clientId, self::IP_ADDRESS, self::T0 + 300);

        // WHEN
        $counter->recordFailure($clientId, self::IP_ADDRESS, self::T0 + 300);
        $blockedBeforeTheEnd = $counter->isBlocked($clientId, self::IP_ADDRESS, self::T0 + 599);
        $blockedAtTheEnd = $counter->isBlocked($clientId, self::IP_ADDRESS, self::T0 + 600);

        // THEN
        self::assertFalse($blockedAtTheFirst);
        self::assertFalse($blockedAtTheNinth);
        self::assertTrue($blockedBeforeTheEnd);
        self::assertFalse($blockedAtTheEnd);
    }

    #[Test]
    public function it_should_not_block_another_couple(): void
    {
        // GIVEN
        $counter = $this->createCounter();
        $clientId = self::freshClientId();
        self::recordFailures($counter, $clientId, self::IP_ADDRESS, 10, self::T0);

        // WHEN
        $blockedAtAnotherAddress = $counter->isBlocked($clientId, '192.0.2.2', self::T0);
        $blockedForAnotherClient = $counter->isBlocked(self::freshClientId(), self::IP_ADDRESS, self::T0);

        // THEN
        self::assertFalse($blockedAtAnotherAddress);
        self::assertFalse($blockedForAnotherClient);
    }

    abstract protected function createCounter(): AuthenticationFailureCounterInterface;

    protected static function freshClientId(): string
    {
        return Base64Url::encode(random_bytes(16));
    }

    protected static function recordFailures(
        AuthenticationFailureCounterInterface $counter,
        string $clientId,
        string $ipAddress,
        int $times,
        int $now,
    ): void {
        for ($i = 0; $i < $times; ++$i) {
            $counter->recordFailure($clientId, $ipAddress, $now);
        }
    }
}
