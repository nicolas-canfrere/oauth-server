<?php

declare(strict_types=1);

namespace App\Core\Application\Keys;

use App\Core\Domain\Jwt\RefusalException;
use App\Core\Domain\Jwt\RefusalReason;
use App\Core\Domain\Keys\ActivationOutcome;
use App\Core\Domain\Keys\Delay;
use App\Core\Domain\Keys\KeyState;
use App\Core\Domain\Keys\KeyStoreInterface;
use App\Core\Domain\Keys\ServerKey;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

/**
 * Activates the server key of the kid at the current instant of the clock, and retires the active key of its
 * algorithm. Returns the kid of the retired key, or null when the algorithm had no active key.
 *
 * The announcement delay is checked first, before any read. An announced key is refused before the end of that delay,
 * unless the command forces. Whether the key exists and is announced is left to the key store, which checks it in the
 * same operation as the change: its answer becomes the refusal.
 */
final readonly class ActivateKeyHandler
{
    public function __construct(
        private KeyStoreInterface $keys,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private int $announcementDelay,
    ) {}

    public function __invoke(ActivateKeyCommand $command): ?string
    {
        $announcement = $this->announcement();
        $now = $this->clock->now()->getTimestamp();
        $key = $this->keys->find($command->kid);
        if ($key !== null && self::isTooEarly($key, $command->force, $now, $announcement)) {
            throw new KeyRefusedException(
                RefusalReason::AnnouncementDelayNotElapsed->value,
                \sprintf('The key cannot be activated without forcing before %s.', gmdate('Y-m-d\TH:i:s\Z', $key->activableAt($announcement))),
            );
        }

        $result = $this->keys->activate($command->kid, $now);
        if ($key === null || $result->outcome !== ActivationOutcome::Activated) {
            throw self::refusal($result->outcome);
        }

        // Only a forced activation can come before the end of the announcement delay.
        $level = $now < $key->activableAt($announcement) ? LogLevel::WARNING : LogLevel::INFO;
        $this->logger->log($level, 'Signing key activated', ['kid' => $key->kid, 'algorithm' => $key->algorithm]);
        if ($result->retired === null) {
            return null;
        }

        $this->logger->info('Signing key retired', ['kid' => $result->retired->kid, 'algorithm' => $result->retired->algorithm]);

        return $result->retired->kid;
    }

    private function announcement(): Delay
    {
        try {
            return new Delay($this->announcementDelay);
        } catch (RefusalException $refusal) {
            throw new KeyRefusedException($refusal->reason->value, $refusal->getMessage());
        }
    }

    /**
     * Only an announced key waits for the end of the announcement delay, and only when the command does not force.
     */
    private static function isTooEarly(ServerKey $key, bool $force, int $now, Delay $announcement): bool
    {
        return $key->state() === KeyState::Announced && !$force && $now < $key->activableAt($announcement);
    }

    private static function refusal(ActivationOutcome $outcome): KeyRefusedException
    {
        return $outcome === ActivationOutcome::NotFound
            ? new KeyRefusedException(RefusalReason::KeyNotFound->value, 'No server key has this kid.')
            : new KeyRefusedException(RefusalReason::KeyNotAnnounced->value, 'The key is not announced: it is active or retired.');
    }
}
