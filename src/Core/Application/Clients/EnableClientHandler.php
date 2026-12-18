<?php

declare(strict_types=1);

namespace App\Core\Application\Clients;

use App\Core\Domain\Clients\ClientChange;
use App\Core\Domain\Clients\ClientStoreInterface;
use App\Core\Domain\Jwt\RefusalReason;
use Psr\Log\LoggerInterface;

final readonly class EnableClientHandler
{
    public function __construct(
        private ClientStoreInterface $clients,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(EnableClientCommand $command): void
    {
        $change = $this->clients->enable($command->clientId);
        if ($change === ClientChange::ClientNotFound) {
            throw ClientRefusedException::clientNotFound();
        }
        if ($change === ClientChange::NotApplicable) {
            throw new ClientRefusedException(RefusalReason::ClientAlreadyActive->value, 'The client is already active.');
        }

        $this->logger->info('Client enabled', ['client_id' => $command->clientId]);
    }
}
