<?php

declare(strict_types=1);

namespace App\Core\Application\Keys;

use App\Core\Domain\Jwt\RefusalException;
use App\Core\Domain\Keys\Delay;
use App\Core\Domain\Keys\KeyState;
use App\Core\Domain\Keys\KeyStoreInterface;
use App\Core\Domain\Keys\ServerKey;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Removes every retired server key whose retention delay has elapsed at the current instant of the clock, and no
 * other key. Returns their kids, in the order of the key store. The retention delay is checked first, before any read.
 */
final readonly class PruneKeysHandler
{
    public function __construct(
        private KeyStoreInterface $keys,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private int $retentionDelay,
    ) {}

    /**
     * @return list<string>
     */
    public function __invoke(PruneKeysCommand $command): array
    {
        try {
            $retention = new Delay($this->retentionDelay);
        } catch (RefusalException $refusal) {
            throw new KeyRefusedException($refusal->reason->value, $refusal->getMessage());
        }

        $now = $this->clock->now()->getTimestamp();
        $pruned = [];
        foreach ($this->keys->all() as $key) {
            if (self::isDue($key, $now, $retention)) {
                $this->keys->remove($key->kid);
                $this->logger->info('Signing key pruned', ['kid' => $key->kid]);
                $pruned[] = $key->kid;
            }
        }

        return $pruned;
    }

    private static function isDue(ServerKey $key, int $now, Delay $retention): bool
    {
        return $key->state() === KeyState::Retired && $key->removableAt($retention) <= $now;
    }
}
