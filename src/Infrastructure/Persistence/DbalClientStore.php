<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Core\Domain\Clients\AuthenticationMethod;
use App\Core\Domain\Clients\Client;
use App\Core\Domain\Clients\ClientChange;
use App\Core\Domain\Clients\ClientId;
use App\Core\Domain\Clients\ClientStoreInterface;
use Doctrine\DBAL\Connection;

/**
 * @phpstan-type Row array{client_id: string, name: string, authentication_method: string, secret_hash: ?string, created_at: int, disabled_at: ?int}
 */
final readonly class DbalClientStore implements ClientStoreInterface
{
    private const string SELECT = <<<'SQL'
        SELECT client_id, name, authentication_method, secret_hash,
            EXTRACT(EPOCH FROM created_at)::bigint AS created_at,
            EXTRACT(EPOCH FROM disabled_at)::bigint AS disabled_at
        FROM client
        SQL;

    public function __construct(
        private Connection $connection,
    ) {}

    #[\Override]
    public function add(Client $client): void
    {
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO client (client_id, name, authentication_method, secret_hash, created_at, disabled_at)
                VALUES (?, ?, ?, ?, to_timestamp(?), to_timestamp(?))
                SQL,
            [$client->clientId, $client->name, $client->authenticationMethod->value, $client->secretHash, $client->createdAt, $client->disabledAt],
        );
    }

    #[\Override]
    public function find(string $clientId): ?Client
    {
        // PostgreSQL rejects a text parameter that is not valid UTF-8 with an error instead of matching no row.
        if (!ClientId::isWellFormed($clientId)) {
            return null;
        }

        /** @var Row|false $row */
        $row = $this->connection->fetchAssociative(self::SELECT . ' WHERE client_id = ?', [$clientId]);

        return $row === false ? null : self::client($row);
    }

    #[\Override]
    public function all(): array
    {
        /** @var list<Row> $rows */
        $rows = $this->connection->fetchAllAssociative(self::SELECT . ' ORDER BY created_at, client_id COLLATE "C"');

        return array_map(self::client(...), $rows);
    }

    #[\Override]
    public function replaceSecretHash(string $clientId, string $secretHash): ClientChange
    {
        return $this->change(
            $clientId,
            "UPDATE client SET secret_hash = ? WHERE client_id = ? AND authentication_method = 'client_secret'",
            [$secretHash, $clientId],
        );
    }

    #[\Override]
    public function disable(string $clientId, int $now): ClientChange
    {
        return $this->change(
            $clientId,
            'UPDATE client SET disabled_at = to_timestamp(?) WHERE client_id = ? AND disabled_at IS NULL',
            [$now, $clientId],
        );
    }

    #[\Override]
    public function enable(string $clientId): ClientChange
    {
        return $this->change(
            $clientId,
            'UPDATE client SET disabled_at = NULL WHERE client_id = ? AND disabled_at IS NOT NULL',
            [$clientId],
        );
    }

    /**
     * @param list<int|string> $parameters
     */
    private function change(string $clientId, string $conditionalUpdate, array $parameters): ClientChange
    {
        // PostgreSQL rejects a text parameter that is not valid UTF-8 with an error instead of matching no row.
        if (!ClientId::isWellFormed($clientId)) {
            return ClientChange::ClientNotFound;
        }

        if ($this->connection->executeStatement($conditionalUpdate, $parameters) > 0) {
            return ClientChange::Applied;
        }

        return $this->find($clientId) === null ? ClientChange::ClientNotFound : ClientChange::NotApplicable;
    }

    /**
     * @param Row $row
     */
    private static function client(array $row): Client
    {
        return new Client(
            $row['client_id'],
            $row['name'],
            AuthenticationMethod::from($row['authentication_method']),
            $row['secret_hash'],
            $row['created_at'],
            $row['disabled_at'],
        );
    }
}
