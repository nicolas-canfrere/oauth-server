<?php

declare(strict_types=1);

namespace App\Tests\TestDoubles\Core\Domain\Keys;

use App\Core\Domain\Keys\ActivationOutcome;
use App\Core\Domain\Keys\ActivationResult;
use App\Core\Domain\Keys\KeyState;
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
    public function all(): array
    {
        $keys = array_values($this->keys);
        usort($keys, static fn(ServerKey $a, ServerKey $b): int => ($a->createdAt <=> $b->createdAt) ?: strcmp($a->kid, $b->kid));

        return $keys;
    }

    #[\Override]
    public function active(string $algorithm): ?ServerKey
    {
        return array_find(
            $this->keys,
            static fn(ServerKey $key): bool => $key->algorithm === $algorithm && $key->state() === KeyState::Active,
        );
    }

    #[\Override]
    public function activate(string $kid, int $now): ActivationResult
    {
        $key = $this->find($kid);
        if ($key === null) {
            return new ActivationResult(ActivationOutcome::NotFound, null);
        }
        if ($key->state() !== KeyState::Announced) {
            return new ActivationResult(ActivationOutcome::NotAnnounced, null);
        }

        $retired = null;
        foreach ($this->keys as $other) {
            if ($other->algorithm === $key->algorithm && $other->state() === KeyState::Active) {
                $retired = self::withInstants($other, $other->activatedAt, $now);
                $this->add($retired);
            }
        }
        $this->add(self::withInstants($key, $now, null));

        return new ActivationResult(ActivationOutcome::Activated, $retired);
    }

    #[\Override]
    public function remove(string $kid): bool
    {
        if (!isset($this->keys[$kid])) {
            return false;
        }

        unset($this->keys[$kid]);

        return true;
    }

    #[\Override]
    public function count(): int
    {
        return \count($this->keys);
    }

    private static function withInstants(ServerKey $key, ?int $activatedAt, ?int $retiredAt): ServerKey
    {
        return new ServerKey($key->kid, $key->algorithm, $key->publicJwk, $key->sealedPrivateJwk, $key->createdAt, $activatedAt, $retiredAt);
    }
}
