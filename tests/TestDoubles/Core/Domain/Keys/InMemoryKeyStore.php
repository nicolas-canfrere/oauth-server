<?php

declare(strict_types=1);

namespace App\Tests\TestDoubles\Core\Domain\Keys;

use App\Core\Domain\Keys\KeyStoreInterface;
use App\Core\Domain\Keys\ServerKey;

/**
 * Keeps the server keys in memory, by kid. Counting them lets a test check that nothing was stored.
 */
final class InMemoryKeyStore implements KeyStoreInterface, \Countable
{
    /** @var array<string, ServerKey> */
    private array $keys = [];

    #[\Override]
    public function add(ServerKey $key): void
    {
        $this->keys[$key->kid] = $key;
    }

    #[\Override]
    public function find(string $kid): ?ServerKey
    {
        return $this->keys[$kid] ?? null;
    }

    #[\Override]
    public function count(): int
    {
        return \count($this->keys);
    }
}
