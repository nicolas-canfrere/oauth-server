<?php

declare(strict_types=1);

namespace App\Core\Application\Keys;

use App\Core\Domain\Jwt\RefusalException;
use App\Core\Domain\Keys\Delay;
use App\Core\Domain\Keys\KeyStoreInterface;
use App\Core\Domain\Keys\ServerKey;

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
                $key->nextTransitionAt($announcement, $retention),
            ),
            $this->keys->all(),
        );
    }
}
