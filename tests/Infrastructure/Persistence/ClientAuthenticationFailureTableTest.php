<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Persistence;

use App\Core\Domain\Jwt\Base64Url;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ClientAuthenticationFailureTableTest extends KernelTestCase
{
    private const string CHECK_VIOLATION = '23514';

    #[Test]
    public function it_should_accept_one_counter_per_client_id_and_ip_address(): void
    {
        // GIVEN
        $connection = self::connection();
        $clientId = self::freshClientId();

        // WHEN
        $inserted = [
            self::insertCounter($connection, $clientId, '192.0.2.1', 1),
            self::insertCounter($connection, $clientId, '192.0.2.2', 1),
            self::insertCounter($connection, self::freshClientId(), '', 1),
        ];

        // THEN
        self::assertSame([1, 1, 1], $inserted);
    }

    #[Test]
    public function it_should_refuse_a_second_counter_of_the_same_couple(): void
    {
        // GIVEN
        $connection = self::connection();
        $clientId = self::freshClientId();
        self::insertCounter($connection, $clientId, '192.0.2.1', 3);

        // WHEN
        // The nested transaction keeps the transaction of the test usable after the refusal.
        $refusal = self::captureRefusal(static fn() => $connection->transactional(
            static fn() => self::insertCounter($connection, $clientId, '192.0.2.1', 1),
        ));

        // THEN
        self::assertInstanceOf(UniqueConstraintViolationException::class, $refusal);
        self::assertSame(
            3,
            $connection->fetchOne(
                'SELECT failures FROM client_authentication_failure WHERE client_id = ? AND ip_address = ?',
                [$clientId, '192.0.2.1'],
            ),
        );
    }

    #[Test]
    #[DataProvider('incoherentRows')]
    public function it_should_refuse_an_incoherent_row(
        string $clientId,
        int $failures,
        string $violatedConstraint,
    ): void {
        // GIVEN
        $connection = self::connection();

        // WHEN
        $refusal = self::captureRefusal(
            static fn() => self::insertCounter($connection, $clientId, '192.0.2.1', $failures),
        );

        // THEN
        self::assertSame(self::CHECK_VIOLATION, $refusal->getSQLState());
        self::assertStringContainsString($violatedConstraint, $refusal->getMessage());
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function incoherentRows(): iterable
    {
        yield 'client id too short' => [
            str_repeat('a', 21),
            1,
            'client_authentication_failure_client_id_check',
        ];
        yield 'client id too long' => [
            str_repeat('a', 23),
            1,
            'client_authentication_failure_client_id_check',
        ];
        yield 'client id with a character out of the alphabet' => [
            str_repeat('a', 21) . '=',
            1,
            'client_authentication_failure_client_id_check',
        ];
        yield 'no failure' => [
            Base64Url::encode(random_bytes(16)),
            0,
            'client_authentication_failure_failures_check',
        ];
    }

    private static function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    private static function freshClientId(): string
    {
        return Base64Url::encode(random_bytes(16));
    }

    private static function insertCounter(
        Connection $connection,
        string $clientId,
        string $ipAddress,
        int $failures,
    ): int|string {
        return $connection->executeStatement(
            <<<'SQL'
                INSERT INTO client_authentication_failure (client_id, ip_address, failures, window_started_at)
                VALUES (?, ?, ?, '2026-12-18 09:30:00+00')
                SQL,
            [$clientId, $ipAddress, $failures],
        );
    }

    private static function captureRefusal(callable $action): DriverException
    {
        try {
            $action();
        } catch (DriverException $refusal) {
            return $refusal;
        }

        self::fail('The database was expected to refuse the statement, but it accepted it.');
    }
}
