<?php

declare(strict_types=1);

namespace App\Core\Domain\Clients;

use App\Core\Domain\Jwt\RefusalException;
use App\Core\Domain\Jwt\RefusalReason;

final readonly class Client
{
    public function __construct(
        public string $clientId,
        public string $name,
        public AuthenticationMethod $authenticationMethod,
        public ?string $secretHash,
        public int $createdAt,
        public ?int $disabledAt,
    ) {}

    public static function register(string $clientId, string $name, ?string $secretHash, int $now): self
    {
        if (preg_match('/\A[^\p{Cc}\p{Zl}\p{Zp}]{1,255}\z/u', $name) !== 1) {
            throw new RefusalException(
                RefusalReason::InvalidClientName,
                'The client name is not 1 to 255 characters without control character or line separator.',
            );
        }

        $authenticationMethod = $secretHash === null ? AuthenticationMethod::None : AuthenticationMethod::ClientSecret;

        return new self($clientId, $name, $authenticationMethod, $secretHash, $now, null);
    }

    public function withSecretHash(string $secretHash): self
    {
        return clone($this, ['secretHash' => $secretHash]);
    }

    public function disable(int $now): self
    {
        return clone($this, ['disabledAt' => $now]);
    }

    public function enable(): self
    {
        return clone($this, ['disabledAt' => null]);
    }

    public function state(): ClientState
    {
        return $this->disabledAt === null ? ClientState::Active : ClientState::Disabled;
    }
}
