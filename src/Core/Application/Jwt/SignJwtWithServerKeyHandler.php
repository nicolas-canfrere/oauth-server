<?php

declare(strict_types=1);

namespace App\Core\Application\Jwt;

use App\Core\Domain\Jwt\Jwt;
use App\Core\Domain\Jwt\Key;
use App\Core\Domain\Jwt\RefusalException;
use App\Core\Domain\Jwt\RefusalReason;
use App\Core\Domain\Keys\KeySeal;
use App\Core\Domain\Keys\KeyStoreInterface;
use App\Core\Domain\Keys\ServerKey;
use Psr\Log\LoggerInterface;

final readonly class SignJwtWithServerKeyHandler
{
    public function __construct(
        private KeyStoreInterface $keys,
        private LoggerInterface $logger,
        #[\SensitiveParameter] private string $encryptionSecret,
    ) {}

    public function __invoke(SignJwtWithServerKeyCommand $command): string
    {
        try {
            $serverKey = $this->keys->active($command->algorithm)
                ?? throw new RefusalException(RefusalReason::NoActiveKey, 'No server key is active for the algorithm.');
            $seal = new KeySeal($this->encryptionSecret);

            return Jwt::sign($command->type, $command->claims, $this->open($seal, $serverKey));
        } catch (RefusalException $refusal) {
            throw new JwtRefusedException($refusal->reason->value, $refusal->getMessage());
        }
    }

    private function open(KeySeal $seal, ServerKey $serverKey): Key
    {
        try {
            return $seal->open($serverKey->sealedPrivateJwk, $serverKey->kid);
        } catch (RefusalException $refusal) {
            $this->logger->error('Signing key unreadable', ['kid' => $serverKey->kid]);

            throw $refusal;
        }
    }
}
