<?php

declare(strict_types=1);

namespace App\Core\Application\Clients;

use App\Core\Domain\Clients\ClientChange;
use App\Core\Domain\Clients\ClientSecret;
use App\Core\Domain\Clients\ClientStoreInterface;
use App\Core\Domain\Jwt\RefusalReason;
use Psr\Log\LoggerInterface;

final readonly class ChangeClientSecretHandler
{
    public function __construct(
        private ClientStoreInterface $clients,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(ChangeClientSecretCommand $command): string
    {
        $secret = ClientSecret::generate();
        $change = $this->clients->replaceSecretHash($command->clientId, ClientSecret::hash($secret));
        if ($change === ClientChange::ClientNotFound) {
            throw ClientRefusedException::clientNotFound();
        }
        if ($change === ClientChange::NotApplicable) {
            throw new ClientRefusedException(RefusalReason::ClientNotConfidential->value, 'The client is public: it has no secret.');
        }

        $this->logger->warning('Client secret changed', ['client_id' => $command->clientId]);

        return $secret;
    }
}
