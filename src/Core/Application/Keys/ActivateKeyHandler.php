<?php

declare(strict_types=1);

namespace App\Core\Application\Keys;

use App\Core\Domain\Jwt\RefusalException;
use App\Core\Domain\Jwt\RefusalReason;
use App\Core\Domain\Keys\ActivationOutcome;
use App\Core\Domain\Keys\Delay;
use App\Core\Domain\Keys\KeyStoreInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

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
        if ($key !== null && !$command->force && $key->isTooEarlyToActivate($now, $announcement)) {
            throw new KeyRefusedException(
                RefusalReason::AnnouncementDelayNotElapsed->value,
                \sprintf('The key cannot be activated without forcing before %s.', gmdate('Y-m-d\TH:i:s\Z', $key->activableAt($announcement))),
            );
        }

        $result = $this->keys->activate($command->kid, $now);
        if ($key === null || $result->outcome !== ActivationOutcome::Activated) {
            throw self::refusal($result->outcome);
        }

        $level = $key->isTooEarlyToActivate($now, $announcement) ? LogLevel::WARNING : LogLevel::INFO;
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

    private static function refusal(ActivationOutcome $outcome): KeyRefusedException
    {
        return $outcome === ActivationOutcome::NotFound
            ? new KeyRefusedException(RefusalReason::KeyNotFound->value, 'No server key has this kid.')
            : new KeyRefusedException(RefusalReason::KeyNotAnnounced->value, 'The key is not announced: it is active or retired.');
    }
}
