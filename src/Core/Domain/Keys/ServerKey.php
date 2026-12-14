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
}
