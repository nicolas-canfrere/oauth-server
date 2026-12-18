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

final class ClientTableTest extends KernelTestCase
{
    // SQLSTATE of a row that a CHECK constraint refuses.
    private const string CHECK_VIOLATION = '23514';

    #[Test]
    public function it_should_accept_a_confidential_client_with_a_secret_hash_and_a_public_client_without_one(): void
    {
        // GIVEN
        $connection = self::connection();
        $confidential = self::freshClientId();
        $public = self::freshClientId();

        // WHEN
        $inserted = [
            self::insertClient($connection, $confidential, 'Billing API', 'client_secret', hash('sha256', 'x')),
            self::insertClient($connection, $public, 'Mobile app', 'none', null),
        ];

        // THEN
        self::assertSame([1, 1], $inserted);
    }

    #[Test]
    public function it_should_refuse_a_second_client_with_the_same_client_id(): void
    {
        // GIVEN
        $connection = self::connection();
        $clientId = self::freshClientId();
        self::insertClient($connection, $clientId, 'Billing API', 'none', null);

        // WHEN
        // The nested transaction keeps the transaction of the test usable after the refusal.
        $refusal = self::captureRefusal(static fn() => $connection->transactional(
            static fn() => self::insertClient($connection, $clientId, 'Mobile app', 'none', null),
        ));

        // THEN
        self::assertInstanceOf(UniqueConstraintViolationException::class, $refusal);
        self::assertSame(
            'Billing API',
            $connection->fetchOne('SELECT name FROM client WHERE client_id = ?', [$clientId]),
        );
    }

    #[Test]
    #[DataProvider('incoherentRows')]
    public function it_should_refuse_an_incoherent_row(
        string $authenticationMethod,
        ?string $secretHash,
        string $violatedConstraint,
    ): void {
        // GIVEN
        $connection = self::connection();

        // WHEN
        $refusal = self::captureRefusal(static fn() => self::insertClient(
            $connection,
            self::freshClientId(),
            'Billing API',
            $authenticationMethod,
            $secretHash,
        ));

        // THEN
        self::assertSame(self::CHECK_VIOLATION, $refusal->getSQLState());
        self::assertStringContainsString($violatedConstraint, $refusal->getMessage());
    }

    /**
     * @return iterable<string, array{string, ?string, string}>
     */
    public static function incoherentRows(): iterable
    {
        yield 'unknown authentication method' => [
            'client_secret_basic',
            null,
            'client_authentication_method_check',
        ];
        yield 'public client with a secret hash' => [
            'none',
            str_repeat('a', 64),
            'client_secret_hash_presence_check',
        ];
        yield 'confidential client without a secret hash' => [
            'client_secret',
            null,
            'client_secret_hash_presence_check',
        ];
        yield 'secret instead of its hash' => [
            'client_secret',
            str_repeat('s', 43),
            'client_secret_hash_format_check',
        ];
        yield 'uppercase secret hash' => [
            'client_secret',
            str_repeat('A', 64),
            'client_secret_hash_format_check',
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

    private static function insertClient(
        Connection $connection,
        string $clientId,
        string $name,
        string $authenticationMethod,
        ?string $secretHash,
    ): int|string {
        return $connection->executeStatement(
            <<<'SQL'
                INSERT INTO client (client_id, name, authentication_method, secret_hash, created_at, disabled_at)
                VALUES (?, ?, ?, ?, '2026-12-18 09:30:00+00', NULL)
                SQL,
            [$clientId, $name, $authenticationMethod, $secretHash],
        );
    }

    /**
     * Any other exception goes through: the test fails on it.
     */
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
