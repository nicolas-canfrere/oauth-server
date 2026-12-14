<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Core\Domain\Keys\ActivationOutcome;
use App\Core\Domain\Keys\ActivationResult;
use App\Core\Domain\Keys\KeyState;
use App\Core\Domain\Keys\KeyStoreInterface;
use App\Core\Domain\Keys\ServerKey;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Keeps the server keys in the `signing_key` table. An instant is written by `to_timestamp` and read back by
 * `EXTRACT(EPOCH …)`, so that it stays a whole number of Unix seconds from end to end. The sealed key is bound as a
 * large object, which `pdo_pgsql` sends as `bytea` bytes, and is read back in hexadecimal, a text that the driver
 * returns as such where it returns a `bytea` column as a stream.
 *
 * @phpstan-type Row array{kid: string, algorithm: string, public_jwk: string, sealed_private_jwk: string, created_at: int, activated_at: ?int, retired_at: ?int}
 */
final readonly class DbalKeyStore implements KeyStoreInterface
{
    private const string SELECT = <<<'SQL'
        SELECT kid, algorithm, public_jwk, encode(sealed_private_jwk, 'hex') AS sealed_private_jwk,
            EXTRACT(EPOCH FROM created_at)::bigint AS created_at,
            EXTRACT(EPOCH FROM activated_at)::bigint AS activated_at,
            EXTRACT(EPOCH FROM retired_at)::bigint AS retired_at
        FROM signing_key
        SQL;

    public function __construct(
        private Connection $connection,
    ) {}

    #[\Override]
    public function add(ServerKey $key): void
    {
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO signing_key (kid, algorithm, public_jwk, sealed_private_jwk, created_at, activated_at, retired_at)
                VALUES (?, ?, ?, ?, to_timestamp(?), to_timestamp(?), to_timestamp(?))
                SQL,
            [$key->kid, $key->algorithm, $key->publicJwk, $key->sealedPrivateJwk, $key->createdAt, $key->activatedAt, $key->retiredAt],
            [3 => ParameterType::LARGE_OBJECT],
        );
    }

    #[\Override]
    public function find(string $kid): ?ServerKey
    {
        /** @var Row|false $row */
        $row = $this->connection->fetchAssociative(self::SELECT . ' WHERE kid = ?', [$kid]);

        return $row === false ? null : self::serverKey($row);
    }

    /**
     * The `C` collation compares the kids byte for byte, whatever the collation of the database.
     */
    #[\Override]
    public function all(): array
    {
        /** @var list<Row> $rows */
        $rows = $this->connection->fetchAllAssociative(self::SELECT . ' ORDER BY created_at, kid COLLATE "C"');

        return array_map(self::serverKey(...), $rows);
    }

    #[\Override]
    public function active(string $algorithm): ?ServerKey
    {
        /** @var Row|false $row */
        $row = $this->connection->fetchAssociative(
            self::SELECT . ' WHERE algorithm = ? AND activated_at IS NOT NULL AND retired_at IS NULL',
            [$algorithm],
        );

        return $row === false ? null : self::serverKey($row);
    }

    /**
     * Locks first every row of the algorithm of the key, so that two activations for the same algorithm run one after
     * the other: the second one sees the key that the first one activated.
     */
    #[\Override]
    public function activate(string $kid, int $now): ActivationResult
    {
        return $this->connection->transactional(function () use ($kid, $now): ActivationResult {
            /** @var list<Row> $rows */
            $rows = $this->connection->fetchAllAssociative(
                self::SELECT . ' WHERE algorithm = (SELECT algorithm FROM signing_key WHERE kid = ?) FOR UPDATE',
                [$kid],
            );
            $keysOfItsAlgorithm = array_map(self::serverKey(...), $rows);
            $key = array_find($keysOfItsAlgorithm, static fn(ServerKey $key): bool => $key->kid === $kid);
            if ($key === null) {
                return new ActivationResult(ActivationOutcome::NotFound, null);
            }
            if ($key->state() !== KeyState::Announced) {
                return new ActivationResult(ActivationOutcome::NotAnnounced, null);
            }

            $active = array_find($keysOfItsAlgorithm, static fn(ServerKey $key): bool => $key->state() === KeyState::Active);
            $retired = $active?->retire($now);
            // The retirement comes first: the unique index allows one active key per algorithm.
            if ($retired !== null) {
                $this->updateInstants($retired);
            }
            $this->updateInstants($key->activate($now));

            return new ActivationResult(ActivationOutcome::Activated, $retired);
        });
    }

    #[\Override]
    public function remove(string $kid): bool
    {
        return $this->connection->executeStatement('DELETE FROM signing_key WHERE kid = ?', [$kid]) > 0;
    }

    private function updateInstants(ServerKey $key): void
    {
        $this->connection->executeStatement(
            'UPDATE signing_key SET activated_at = to_timestamp(?), retired_at = to_timestamp(?) WHERE kid = ?',
            [$key->activatedAt, $key->retiredAt, $key->kid],
        );
    }

    /**
     * @param Row $row
     */
    private static function serverKey(array $row): ServerKey
    {
        return new ServerKey(
            $row['kid'],
            $row['algorithm'],
            $row['public_jwk'],
            sodium_hex2bin($row['sealed_private_jwk']),
            $row['created_at'],
            $row['activated_at'],
            $row['retired_at'],
        );
    }
}
