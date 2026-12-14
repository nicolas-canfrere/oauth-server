<?php

declare(strict_types=1);

namespace App\Core\Application\Keys;

use App\Core\Domain\Jwt\RefusalException;
use App\Core\Domain\Keys\Delay;
use App\Core\Domain\Keys\KeyState;
use App\Core\Domain\Keys\KeyStoreInterface;
use App\Core\Domain\Keys\ServerKey;

/**
 * Lists every server key, whatever its state, in the order of the key store, with its state and the next instant at
 * which it can change. Both delays are checked first, even when there is no key.
 */
final readonly class ListKeysHandler
{
    public function __construct(
        private KeyStoreInterface $keys,
        private int $announcementDelay,
        private int $retentionDelay,
    ) {}

    /**
     * @return list<ListedKey>
     */
    public function __invoke(ListKeysQuery $query): array
    {
        try {
            $announcement = new Delay($this->announcementDelay);
            $retention = new Delay($this->retentionDelay);
        } catch (RefusalException $refusal) {
            throw new KeyRefusedException($refusal->reason->value, $refusal->getMessage());
        }

        return array_map(
            static fn(ServerKey $key): ListedKey => new ListedKey(
                $key->kid,
                $key->algorithm,
                $key->state()->value,
                match ($key->state()) {
                    KeyState::Announced => $key->activableAt($announcement),
                    KeyState::Active => null,
                    KeyState::Retired => $key->removableAt($retention),
                },
            ),
            $this->keys->all(),
        );
    }
}
