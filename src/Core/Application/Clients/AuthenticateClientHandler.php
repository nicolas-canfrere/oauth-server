<?php

declare(strict_types=1);

namespace App\Core\Application\Clients;

use App\Core\Domain\Clients\Client;
use App\Core\Domain\Clients\ClientId;
use App\Core\Domain\Clients\ClientSecret;
use App\Core\Domain\Clients\ClientState;
use App\Core\Domain\Clients\ClientStoreInterface;
use App\Core\Domain\Clients\SecretVerification;
use App\Core\Domain\Jwt\RefusalReason;
use Psr\Log\LoggerInterface;

final readonly class AuthenticateClientHandler
{
    public function __construct(
        private ClientStoreInterface $clients,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(AuthenticateClientCommand $command): IdentifiedClient
    {
        $client = $this->clients->find($command->clientId);
        $secret = $command->presentedSecret;
        $cause = $secret === null ? self::causeWithoutSecret($client) : self::causeWithSecret($client, $secret);

        if ($cause !== null) {
            $this->logger->notice('Client authentication failed', [
                'cause' => $cause->value,
                'client_id' => ClientId::isWellFormed($command->clientId) ? $command->clientId : null,
                'ip_address' => $command->ipAddress,
            ]);

            throw new ClientRefusedException(RefusalReason::ClientAuthenticationFailed->value, 'Client authentication failed.');
        }

        return new IdentifiedClient($command->clientId, $secret !== null);
    }

    private static function causeWithSecret(?Client $client, #[\SensitiveParameter] string $secret): ?AuthenticationFailureCause
    {
        return match (ClientSecret::verify($client, $secret)) {
            SecretVerification::Valid => null,
            SecretVerification::UnknownClient => AuthenticationFailureCause::UnknownClient,
            SecretVerification::PublicClient => AuthenticationFailureCause::UnexpectedSecret,
            SecretVerification::DisabledClient => AuthenticationFailureCause::DisabledClient,
            SecretVerification::WrongSecret => AuthenticationFailureCause::WrongSecret,
        };
    }

    private static function causeWithoutSecret(?Client $client): ?AuthenticationFailureCause
    {
        return match (true) {
            $client === null => AuthenticationFailureCause::UnknownClient,
            $client->state() === ClientState::Disabled => AuthenticationFailureCause::DisabledClient,
            $client->authenticationMethod->usesSecret() => AuthenticationFailureCause::MissingSecret,
            default => null,
        };
    }
}
