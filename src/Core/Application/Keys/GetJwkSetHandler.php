<?php

declare(strict_types=1);

namespace App\Core\Application\Keys;

use App\Core\Domain\Jwt\JwkSet;
use App\Core\Domain\Jwt\RefusalException;
use App\Core\Domain\Keys\Delay;
use App\Core\Domain\Keys\KeyStoreInterface;
use App\Core\Domain\Keys\ServerKey;

final readonly class GetJwkSetHandler
{
    public function __construct(
        private KeyStoreInterface $keys,
        private int $announcementDelay,
    ) {}

    public function __invoke(GetJwkSetQuery $query): PublishedJwkSet
    {
        $announcement = $this->announcement();

        return new PublishedJwkSet(
            JwkSet::write(array_map(static fn(ServerKey $key): string => $key->publicJwk, $this->keys->all())),
            min(ServerKey::MAX_CACHE_AGE, $announcement->seconds),
        );
    }

    private function announcement(): Delay
    {
        try {
            return new Delay($this->announcementDelay);
        } catch (RefusalException $refusal) {
            throw new KeyRefusedException($refusal->reason->value, $refusal->getMessage());
        }
    }
}
