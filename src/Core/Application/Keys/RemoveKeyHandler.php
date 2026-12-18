<?php

declare(strict_types=1);

namespace App\Core\Application\Keys;

use App\Core\Domain\Jwt\RefusalReason;
use App\Core\Domain\Keys\KeyStoreInterface;
use Psr\Log\LoggerInterface;

final readonly class RemoveKeyHandler
{
    public function __construct(
        private KeyStoreInterface $keys,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(RemoveKeyCommand $command): void
    {
        $key = $this->keys->find($command->kid);
        if ($key === null || !$this->keys->remove($command->kid)) {
            throw new KeyRefusedException(RefusalReason::KeyNotFound->value, 'No server key has this kid.');
        }

        $this->logger->warning('Signing key removed', ['kid' => $key->kid, 'state' => $key->state()->value]);
    }
}
