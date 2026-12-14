<?php

declare(strict_types=1);

namespace App\Core\Domain\Keys;

/**
 * A signing key created by the server, as the key store keeps it. The private JWK is sealed: opaque bytes that only
 * `KeySeal` opens. The instants are whole Unix seconds.
 */
final readonly class ServerKey
{
    public function __construct(
        public string $kid,
        public string $algorithm,
        public string $publicJwk,
        public string $sealedPrivateJwk,
        public int $createdAt,
        public ?int $activatedAt,
        public ?int $retiredAt,
    ) {}

    /**
     * A key created at the instant: neither activated nor retired yet.
     */
    public static function announce(string $kid, string $algorithm, string $publicJwk, string $sealedPrivateJwk, int $now): self
    {
        return new self($kid, $algorithm, $publicJwk, $sealedPrivateJwk, $now, null, null);
    }

    /**
     * The key with the instant as its activation instant. Does not check the state: the activation of the key store
     * does, in the same operation as the change.
     */
    public function activate(int $now): self
    {
        return clone($this, ['activatedAt' => $now]);
    }

    /**
     * The key with the instant as its retirement instant. Does not check the state: the activation of the key store
     * does, in the same operation as the change.
     */
    public function retire(int $now): self
    {
        return clone($this, ['retiredAt' => $now]);
    }

    /**
     * Announced without an activation instant, active with one and no retirement instant, retired with both.
     */
    public function state(): KeyState
    {
        if ($this->activatedAt === null) {
            return KeyState::Announced;
        }

        return $this->retiredAt === null ? KeyState::Active : KeyState::Retired;
    }

    /**
     * The first instant at which the key can be activated without forcing.
     */
    public function activableAt(Delay $announcement): int
    {
        return $this->createdAt + $announcement->seconds;
    }

    /**
     * Whether the key still waits for the end of the announcement delay. Only an announced key waits for it.
     */
    public function isTooEarlyToActivate(int $now, Delay $announcement): bool
    {
        return $this->state() === KeyState::Announced && $now < $this->activableAt($announcement);
    }

    /**
     * Whether the retention delay of the key has elapsed. Only a retired key can be pruned.
     */
    public function isPrunable(int $now, Delay $retention): bool
    {
        return $this->state() === KeyState::Retired && $this->retentionEndsAt($retention) <= $now;
    }

    /**
     * The first instant at which an announced key can be activated without forcing, or at which a retired key can be
     * pruned. An active key waits for no instant.
     */
    public function nextTransitionAt(Delay $announcement, Delay $retention): ?int
    {
        return match ($this->state()) {
            KeyState::Announced => $this->activableAt($announcement),
            KeyState::Active => null,
            KeyState::Retired => $this->retentionEndsAt($retention),
        };
    }

    /**
     * Only a retired key has a retirement instant to count from: it is asked of no other.
     */
    private function retentionEndsAt(Delay $retention): int
    {
        return $this->retiredAt + $retention->seconds;
    }
}
