<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Persistence;

use App\Core\Domain\Clients\AuthenticationFailureCounterInterface;
use App\Infrastructure\Persistence\DbalAuthenticationFailureCounter;
use App\Tests\Core\Domain\Clients\AbstractAuthenticationFailureCounterTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;

final class DbalAuthenticationFailureCounterTest extends AbstractAuthenticationFailureCounterTestCase
{
    #[Test]
    public function it_should_remove_the_expired_counters_of_every_couple_when_it_records_a_failure(): void
    {
        // GIVEN
        $counter = $this->createCounter();
        $couples = [self::freshClientId(), self::freshClientId(), self::freshClientId()];
        $counter->recordFailure($couples[0], self::IP_ADDRESS, self::T0);
        $counter->recordFailure($couples[1], self::IP_ADDRESS, self::T0 + 299);
        $rowsBefore = $this->rows();

        // WHEN
        $counter->recordFailure($couples[2], self::IP_ADDRESS, self::T0 + 300);

        // THEN
        $clientIds = array_column($this->rows(), 'client_id');
        sort($clientIds);
        $expected = [$couples[1], $couples[2]];
        sort($expected);
        self::assertCount(2, $rowsBefore);
        self::assertSame($expected, $clientIds);
    }

    #[Test]
    public function it_should_restart_the_expired_counter_of_a_couple_at_one_failure(): void
    {
        // GIVEN
        $counter = $this->createCounter();
        $clientId = self::freshClientId();
        $counter->recordFailure($clientId, self::IP_ADDRESS, self::T0);

        // WHEN
        $counter->recordFailure($clientId, self::IP_ADDRESS, self::T0 + 300);

        // THEN
        self::assertSame(
            [[
                'client_id' => $clientId,
                'ip_address' => self::IP_ADDRESS,
                'failures' => 1,
                'window_started_at' => self::T0 + 300,
            ]],
            $this->rows(),
        );
    }

    #[\Override]
    protected function createCounter(): AuthenticationFailureCounterInterface
    {
        return new DbalAuthenticationFailureCounter($this->connection());
    }

    private function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    /**
     * @return list<array{client_id: string, ip_address: string, failures: int, window_started_at: int}>
     */
    private function rows(): array
    {
        /** @var list<array{client_id: string, ip_address: string, failures: int, window_started_at: int}> */
        return $this->connection()->fetchAllAssociative(
            'SELECT client_id, ip_address, failures, EXTRACT(EPOCH FROM window_started_at)::bigint AS window_started_at FROM client_authentication_failure ORDER BY client_id',
        );
    }
}
