<?php

declare(strict_types=1);

namespace App\Core\Application\Clients;

use App\Core\Domain\Clients\AuthenticationFailureCounterInterface;
use App\Core\Domain\Clients\Client;
use App\Core\Domain\Clients\ClientId;
use App\Core\Domain\Clients\ClientSecret;
use App\Core\Domain\Clients\ClientState;
use App\Core\Domain\Clients\ClientStoreInterface;
use App\Core\Domain\Clients\SecretVerification;
use App\Core\Domain\Jwt\RefusalReason;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

final readonly class AuthenticateClientHandler
{
    public function __construct(
        private ClientStoreInterface $clients,
        private AuthenticationFailureCounterInterface $failures,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(AuthenticateClientCommand $command): IdentifiedClient
    {
        $now = $this->clock->now()->getTimestamp();
        $wellFormed = ClientId::isWellFormed($command->clientId);

        if ($wellFormed && $this->failures->isBlocked($command->clientId, $command->ipAddress, $now)) {
            $this->logger->warning('Client authentication throttled', self::logContext(AuthenticationFailureCause::Throttled, $command));

            throw self::refusal();
        }

        $secret = $command->presentedSecret;
        $client = $this->clients->find($command->clientId);
        $cause = $secret === null ? self::causeWithoutSecret($client) : self::causeWithSecret($client, $secret);

        if ($cause !== null) {
            if ($wellFormed) {
                $this->failures->recordFailure($command->clientId, $command->ipAddress, $now);
            }
            $this->logger->notice('Client authentication failed', self::logContext($cause, $command));

            throw self::refusal();
        }

        return new IdentifiedClient($command->clientId, $secret !== null);
    }

    /**
     * @return array{cause: string, client_id: ?string, ip_address: string}
     */
    private static function logContext(AuthenticationFailureCause $cause, AuthenticateClientCommand $command): array
    {
        return [
            'cause' => $cause->value,
            'client_id' => ClientId::isWellFormed($command->clientId) ? $command->clientId : null,
            'ip_address' => $command->ipAddress,
        ];
    }

    private static function refusal(): ClientRefusedException
    {
        return new ClientRefusedException(RefusalReason::ClientAuthenticationFailed->value, 'Client authentication failed.');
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
