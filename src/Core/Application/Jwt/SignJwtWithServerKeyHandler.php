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

/**
 * Signs a JWT with the active server key of the algorithm of the command, opened under the encryption secret. The
 * active key is looked up before the secret is checked, and the secret before the sealed key is opened. A refusal of
 * the domain becomes a `JwtRefusedException` with the same reason and the same message: the handler never lets a type
 * of `Core/Domain` out.
 *
 * A sealed key that does not open is the only refusal logged: nothing in the normal course of the server produces it.
 */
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
