<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SigningKeyTableTest extends KernelTestCase
{
    // SQLSTATE of a row that a CHECK constraint refuses.
    private const string CHECK_VIOLATION = '23514';

    private const string ACTIVATED_AT = '2026-12-14 10:00:00+00';

    #[Test]
    public function it_should_leave_no_table_and_no_column_without_a_comment(): void
    {
        // GIVEN
        $connection = self::connection();

        // WHEN
        $uncommented = $connection->fetchAllAssociative(<<<'SQL'
            SELECT c.relname AS table_name, NULL AS column_name
            FROM pg_class c
            JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE c.relkind = 'r' AND n.nspname = current_schema()
              AND c.relname <> 'doctrine_migration_versions'
              AND obj_description(c.oid, 'pg_class') IS NULL
            UNION ALL
            SELECT c.relname, a.attname
            FROM pg_class c
            JOIN pg_namespace n ON n.oid = c.relnamespace
            JOIN pg_attribute a ON a.attrelid = c.oid AND a.attnum > 0 AND NOT a.attisdropped
            WHERE c.relkind = 'r' AND n.nspname = current_schema()
              AND c.relname <> 'doctrine_migration_versions'
              AND col_description(c.oid, a.attnum) IS NULL
            ORDER BY 1, 2
            SQL);

        // THEN
        self::assertSame([], $uncommented);
        self::assertSame(1, $connection->fetchOne(
            "SELECT count(*) FROM pg_class WHERE relname = 'signing_key' AND relkind = 'r'",
        ));
    }

    #[Test]
    public function it_should_refuse_a_second_active_key_of_the_same_algorithm(): void
    {
        // GIVEN
        $connection = self::connection();
        self::insertKey($connection, 'RS256', self::ACTIVATED_AT, null);
        $announced = self::insertKey($connection, 'RS256', null, null);

        // WHEN
        $refusal = self::captureRefusal(static fn() => self::activate($connection, $announced));

        // THEN
        self::assertInstanceOf(UniqueConstraintViolationException::class, $refusal);
    }

    #[Test]
    public function it_should_accept_one_active_key_per_algorithm(): void
    {
        // GIVEN
        $connection = self::connection();
        self::insertKey($connection, 'RS256', self::ACTIVATED_AT, null);
        $announced = self::insertKey($connection, 'ES256', null, null);

        // WHEN
        $updated = self::activate($connection, $announced);

        // THEN
        self::assertSame(1, $updated);
        self::assertSame(2, $connection->fetchOne(
            'SELECT count(*) FROM signing_key WHERE activated_at IS NOT NULL AND retired_at IS NULL',
        ));
    }

    #[Test]
    public function it_should_refuse_an_algorithm_other_than_rs256_and_es256(): void
    {
        // GIVEN
        $connection = self::connection();

        // WHEN
        $refusal = self::captureRefusal(static fn() => self::insertKey($connection, 'HS256', null, null));

        // THEN
        self::assertSame(self::CHECK_VIOLATION, $refusal->getSQLState());
    }

    #[Test]
    public function it_should_refuse_a_retired_key_that_was_never_activated(): void
    {
        // GIVEN
        $connection = self::connection();

        // WHEN
        $refusal = self::captureRefusal(
            static fn() => self::insertKey($connection, 'RS256', null, self::ACTIVATED_AT),
        );

        // THEN
        self::assertSame(self::CHECK_VIOLATION, $refusal->getSQLState());
    }

    private static function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    /**
     * Inserts a row with a fresh kid, and returns that kid.
     */
    private static function insertKey(
        Connection $connection,
        string $algorithm,
        ?string $activatedAt,
        ?string $retiredAt,
    ): string {
        $kid = bin2hex(random_bytes(16));
        $connection->executeStatement(
            <<<'SQL'
                INSERT INTO signing_key (kid, algorithm, public_jwk, sealed_private_jwk, created_at, activated_at, retired_at)
                VALUES (?, ?, '{}', decode('00', 'hex'), '2026-12-14 09:00:00+00', ?, ?)
                SQL,
            [$kid, $algorithm, $activatedAt, $retiredAt],
        );

        return $kid;
    }

    private static function activate(Connection $connection, string $kid): int|string
    {
        return $connection->executeStatement(
            'UPDATE signing_key SET activated_at = ? WHERE kid = ?',
            [self::ACTIVATED_AT, $kid],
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
