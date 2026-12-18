<?php

declare(strict_types=1);

namespace App\Core\Application\Clients;

use App\Core\Domain\Clients\AuthenticationMethod;
use App\Core\Domain\Clients\Client;
use App\Core\Domain\Clients\ClientId;
use App\Core\Domain\Clients\ClientSecret;
use App\Core\Domain\Clients\ClientStoreInterface;
use App\Core\Domain\Jwt\RefusalException;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

final readonly class RegisterClientHandler
{
    public function __construct(
        private ClientStoreInterface $clients,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(RegisterClientCommand $command): RegisteredClient
    {
        try {
            $authenticationMethod = AuthenticationMethod::named($command->authenticationMethod);
            $secret = $authenticationMethod->usesSecret() ? ClientSecret::generate() : null;
            $client = Client::register(
                ClientId::generate(),
                $command->name,
                $authenticationMethod,
                $secret === null ? null : ClientSecret::hash($secret),
                $this->clock->now()->getTimestamp(),
            );
        } catch (RefusalException $refusal) {
            throw new ClientRefusedException($refusal->reason->value, $refusal->getMessage());
        }

        $this->clients->add($client);
        $this->logger->info('Client registered', [
            'client_id' => $client->clientId,
            'authentication_method' => $authenticationMethod->value,
        ]);

        return new RegisteredClient($client->clientId, $secret);
    }
}
