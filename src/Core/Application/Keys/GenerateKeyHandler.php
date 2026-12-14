<?php

declare(strict_types=1);

namespace App\Core\Application\Keys;

use App\Core\Domain\Jwt\Key;
use App\Core\Domain\Jwt\KeyGenerator;
use App\Core\Domain\Jwt\RefusalException;
use App\Core\Domain\Keys\KeySeal;
use App\Core\Domain\Keys\KeyStoreInterface;
use App\Core\Domain\Keys\ServerKey;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Creates a server key for the algorithm of the command, announced from the current instant of the clock: its private
 * JWK is stored sealed under the encryption secret, its public form in clear beside it. Returns its kid.
 *
 * The algorithm is checked before the encryption secret. A refusal of the domain becomes a `KeyRefusedException` with
 * the same reason and the same message: the handler never lets a type of `Core/Domain` out.
 */
final readonly class GenerateKeyHandler
{
    public function __construct(
        private KeyStoreInterface $keys,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        #[\SensitiveParameter] private string $encryptionSecret,
    ) {}

    public function __invoke(GenerateKeyCommand $command): string
    {
        try {
            $privateJwk = KeyGenerator::generate($command->algorithm);
            $sealedPrivateJwk = (new KeySeal($this->encryptionSecret))->seal($privateJwk);
        } catch (RefusalException $refusal) {
            throw new KeyRefusedException($refusal->reason->value, $refusal->getMessage());
        }

        $key = Key::fromJwk($privateJwk, null);
        $kid = $key->thumbprint();
        $this->keys->add(new ServerKey(
            $kid,
            $command->algorithm,
            $key->publicJwk(),
            $sealedPrivateJwk,
            $this->clock->now()->getTimestamp(),
            null,
            null,
        ));
        $this->logger->info('Signing key created', ['kid' => $kid, 'algorithm' => $command->algorithm]);

        return $kid;
    }
}
