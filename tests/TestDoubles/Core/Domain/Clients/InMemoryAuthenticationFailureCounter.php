<?php

declare(strict_types=1);

namespace App\Tests\TestDoubles\Core\Domain\Clients;

use App\Core\Domain\Clients\AuthenticationFailureCounterInterface;

final class InMemoryAuthenticationFailureCounter implements AuthenticationFailureCounterInterface, \Countable
{
    /** @var array<string, array{failures: int, windowStartedAt: int}> */
    private array $counters = [];

    #[\Override]
    public function isBlocked(string $clientId, string $ipAddress, int $now): bool
    {
        $counter = $this->counters[self::key($clientId, $ipAddress)] ?? null;

        return $counter !== null
            && $counter['failures'] >= self::THRESHOLD
            && $now < $counter['windowStartedAt'] + self::WINDOW;
    }

    #[\Override]
    public function recordFailure(string $clientId, string $ipAddress, int $now): void
    {
        $key = self::key($clientId, $ipAddress);
        $counter = $this->counters[$key] ?? null;

        $this->counters[$key] = $counter === null || $now >= $counter['windowStartedAt'] + self::WINDOW
            ? ['failures' => 1, 'windowStartedAt' => $now]
            : ['failures' => $counter['failures'] + 1, 'windowStartedAt' => $counter['windowStartedAt']];
    }

    #[\Override]
    public function count(): int
    {
        return \count($this->counters);
    }

    public function failures(string $clientId, string $ipAddress): int
    {
        return $this->counters[self::key($clientId, $ipAddress)]['failures'] ?? 0;
    }

    private static function key(string $clientId, string $ipAddress): string
    {
        return $clientId . "\0" . $ipAddress;
    }
}
