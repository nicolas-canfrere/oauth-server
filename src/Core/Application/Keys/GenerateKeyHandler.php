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
        $this->keys->add(ServerKey::announce(
            $kid,
            $command->algorithm,
            $key->publicJwk(),
            $sealedPrivateJwk,
            $this->clock->now()->getTimestamp(),
        ));
        $this->logger->info('Signing key created', ['kid' => $kid, 'algorithm' => $command->algorithm]);

        return $kid;
    }
}
