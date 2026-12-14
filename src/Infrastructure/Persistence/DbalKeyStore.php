<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Core\Domain\Keys\KeyStoreInterface;
use App\Core\Domain\Keys\ServerKey;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Keeps the server keys in the `signing_key` table. An instant is written by `to_timestamp` and read back by
 * `EXTRACT(EPOCH …)`, so that it stays a whole number of Unix seconds from end to end. The sealed key is bound as a
 * large object, which `pdo_pgsql` sends as `bytea` bytes, and is read back in hexadecimal, a text that the driver
 * returns as such where it returns a `bytea` column as a stream.
 */
final readonly class DbalKeyStore implements KeyStoreInterface
{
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
        /** @var array{kid: string, algorithm: string, public_jwk: string, sealed_private_jwk: string, created_at: int, activated_at: ?int, retired_at: ?int}|false $row */
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT kid, algorithm, public_jwk, encode(sealed_private_jwk, 'hex') AS sealed_private_jwk,
                    EXTRACT(EPOCH FROM created_at)::bigint AS created_at,
                    EXTRACT(EPOCH FROM activated_at)::bigint AS activated_at,
                    EXTRACT(EPOCH FROM retired_at)::bigint AS retired_at
                FROM signing_key
                WHERE kid = ?
                SQL,
            [$kid],
        );
        if ($row === false) {
            return null;
        }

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
