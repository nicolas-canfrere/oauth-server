<?php

declare(strict_types=1);

namespace App\Core\Application\Clients;

use App\Core\Domain\Clients\ClientChange;
use App\Core\Domain\Clients\ClientStoreInterface;
use App\Core\Domain\Jwt\RefusalReason;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

final readonly class DisableClientHandler
{
    public function __construct(
        private ClientStoreInterface $clients,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(DisableClientCommand $command): void
    {
        $change = $this->clients->disable($command->clientId, $this->clock->now()->getTimestamp());
        if ($change === ClientChange::ClientNotFound) {
            throw ClientRefusedException::clientNotFound();
        }
        if ($change === ClientChange::NotApplicable) {
            throw new ClientRefusedException(RefusalReason::ClientAlreadyDisabled->value, 'The client is already disabled.');
        }

        $this->logger->warning('Client disabled', ['client_id' => $command->clientId]);
    }
}
