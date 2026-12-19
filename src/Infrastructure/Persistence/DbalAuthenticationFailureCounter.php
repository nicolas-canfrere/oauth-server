<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Core\Domain\Clients\AuthenticationFailureCounterInterface;
use Doctrine\DBAL\Connection;

final readonly class DbalAuthenticationFailureCounter implements AuthenticationFailureCounterInterface
{
    public function __construct(
        private Connection $connection,
    ) {}

    #[\Override]
    public function isBlocked(string $clientId, string $ipAddress, int $now): bool
    {
        return $this->connection->fetchOne(
            <<<'SQL'
                SELECT 1 FROM client_authentication_failure
                WHERE client_id = ? AND ip_address = ? AND failures >= ?
                    AND window_started_at > to_timestamp(?) - make_interval(secs => ?)
                SQL,
            [$clientId, $ipAddress, self::THRESHOLD, $now, self::WINDOW],
        ) !== false;
    }

    #[\Override]
    public function recordFailure(string $clientId, string $ipAddress, int $now): void
    {
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO client_authentication_failure AS counter (client_id, ip_address, failures, window_started_at)
                VALUES (?, ?, 1, to_timestamp(?))
                ON CONFLICT (client_id, ip_address) DO UPDATE SET
                    failures = CASE WHEN counter.window_started_at <= EXCLUDED.window_started_at - make_interval(secs => ?) THEN 1 ELSE counter.failures + 1 END,
                    window_started_at = CASE WHEN counter.window_started_at <= EXCLUDED.window_started_at - make_interval(secs => ?) THEN EXCLUDED.window_started_at ELSE counter.window_started_at END
                SQL,
            [$clientId, $ipAddress, $now, self::WINDOW, self::WINDOW],
        );

        $this->connection->executeStatement(
            <<<'SQL'
                DELETE FROM client_authentication_failure WHERE window_started_at <= to_timestamp(?) - make_interval(secs => ?)
                SQL,
            [$now, self::WINDOW],
        );
    }
}
