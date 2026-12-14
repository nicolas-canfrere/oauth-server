<?php

declare(strict_types=1);

namespace App\Core\Application\Keys;

use App\Core\Domain\Jwt\JwkSet;
use App\Core\Domain\Jwt\RefusalException;
use App\Core\Domain\Keys\Delay;
use App\Core\Domain\Keys\KeyStoreInterface;
use App\Core\Domain\Keys\ServerKey;

/**
 * Publishes the public form of every server key, whatever its state, from the public forms stored in clear: it never
 * reads the encryption secret nor a private key.
 *
 * A reader keeps the JWK Set at most an hour, the time during which it still accepts a removed key, and never longer
 * than the announcement delay, so that an announced key is seen before it signs.
 */
final readonly class GetJwkSetHandler
{
    private const int MAX_AGE = 3600;

    public function __construct(
        private KeyStoreInterface $keys,
        private int $announcementDelay,
    ) {}

    public function __invoke(GetJwkSetQuery $query): PublishedJwkSet
    {
        $announcement = $this->announcement();

        return new PublishedJwkSet(
            JwkSet::write(array_map(static fn(ServerKey $key): string => $key->publicJwk, $this->keys->all())),
            min(self::MAX_AGE, $announcement->seconds),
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
