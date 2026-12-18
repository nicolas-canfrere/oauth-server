<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Core\Domain\Clients\AuthenticationMethod;
use App\Core\Domain\Clients\Client;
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
