<?php

declare(strict_types=1);

namespace App\Core\Domain\Keys;

final readonly class ServerKey
{
    public const int MAX_CACHE_AGE = 3600;

    public function __construct(
        public string $kid,
        public string $algorithm,
        public string $publicJwk,
        public string $sealedPrivateJwk,
        public int $createdAt,
        public ?int $activatedAt,
        public ?int $retiredAt,
    ) {}

    public static function announce(string $kid, string $algorithm, string $publicJwk, string $sealedPrivateJwk, int $now): self
    {
        return new self($kid, $algorithm, $publicJwk, $sealedPrivateJwk, $now, null, null);
    }

    public function activate(int $now): self
    {
        return clone($this, ['activatedAt' => $now]);
    }

    public function retire(int $now): self
    {
        return clone($this, ['retiredAt' => $now]);
    }

    public function state(): KeyState
    {
        if ($this->activatedAt === null) {
            return KeyState::Announced;
        }

        return $this->retiredAt === null ? KeyState::Active : KeyState::Retired;
    }

    public function activableAt(Delay $announcement): int
    {
        return $this->createdAt + max(self::MAX_CACHE_AGE, $announcement->seconds);
    }

    public function isTooEarlyToActivate(int $now, Delay $announcement): bool
    {
        return $this->state() === KeyState::Announced && $now < $this->activableAt($announcement);
    }

    public function isPrunable(int $now, Delay $retention): bool
    {
        $retentionEnd = $this->retentionEndsAt($retention);

        return $retentionEnd !== null && $retentionEnd <= $now;
    }

    public function nextTransitionAt(Delay $announcement, Delay $retention): ?int
    {
        return match ($this->state()) {
            KeyState::Announced => $this->activableAt($announcement),
            KeyState::Active, KeyState::Retired => $this->retentionEndsAt($retention),
        };
    }

    private function retentionEndsAt(Delay $retention): ?int
    {
        return $this->retiredAt === null ? null : $this->retiredAt + $retention->seconds;
    }
}
