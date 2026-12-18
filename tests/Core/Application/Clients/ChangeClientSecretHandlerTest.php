<?php

declare(strict_types=1);

namespace App\Tests\Core\Application\Clients;

use App\Core\Application\Clients\ChangeClientSecretCommand;
use App\Core\Application\Clients\ChangeClientSecretHandler;
use App\Core\Application\Clients\ClientRefusedException;
use App\Core\Application\Clients\DisableClientCommand;
use App\Core\Application\Clients\DisableClientHandler;
use App\Core\Application\Clients\EnableClientCommand;
use App\Core\Application\Clients\EnableClientHandler;
use App\Core\Application\Clients\RegisterClientCommand;
use App\Core\Application\Clients\RegisterClientHandler;
use App\Core\Application\Clients\RegisteredClient;
use App\Core\Domain\Clients\ClientSecret;
use App\Core\Domain\Clients\ClientState;
use App\Core\Domain\Clients\SecretVerification;
use App\Core\Domain\Jwt\Base64Url;
use App\Tests\Support\Jwt\RefusalCaptureTrait;
use App\Tests\TestDoubles\Core\Domain\Clients\InMemoryClientStore;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class ChangeClientSecretHandlerTest extends TestCase
{
    use RefusalCaptureTrait;

    // 2026-12-18T09:30:00Z.
    private const int T0 = 1797586200;

    #[Test]
    public function it_should_replace_the_secret_and_stop_accepting_the_old_one(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $clock = self::clock();
        $client = self::register($clients, $clock, 'client_secret');
        $before = (array) $clients->find($client->clientId);
        $clock->sleep(60);
        $handler = self::handler($clients);

        // WHEN
        $secret = $handler(new ChangeClientSecretCommand($client->clientId));

        // THEN
        self::assertMatchesRegularExpression('/\A[A-Za-z0-9_-]{43}\z/', $secret);
        self::assertNotSame($client->secret, $secret);
        $stored = $clients->find($client->clientId);
        self::assertNotNull($stored);
        self::assertSame(array_replace($before, ['secretHash' => hash('sha256', $secret)]), (array) $stored);
        self::assertSame(ClientState::Active, $stored->state());
        self::assertSame(SecretVerification::Valid, ClientSecret::verify($stored, $secret));
        self::assertSame(SecretVerification::WrongSecret, ClientSecret::verify($stored, (string) $client->secret));
    }

    #[Test]
    public function it_should_change_the_secret_of_a_disabled_client_and_leave_it_disabled(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $clock = self::clock();
        $client = self::register($clients, $clock, 'client_secret');
        self::disable($clients, $clock, $client->clientId);
        $clock->sleep(60);
        $handler = self::handler($clients);

        // WHEN
        $secret = $handler(new ChangeClientSecretCommand($client->clientId));

        // THEN
        self::assertSame(self::T0, $clients->find($client->clientId)?->disabledAt);
        self::assertSame(SecretVerification::DisabledClient, ClientSecret::verify($clients->find($client->clientId), $secret));
        (new EnableClientHandler($clients, new NullLogger()))(new EnableClientCommand($client->clientId));
        self::assertSame(SecretVerification::Valid, ClientSecret::verify($clients->find($client->clientId), $secret));
        self::assertSame(
            SecretVerification::WrongSecret,
            ClientSecret::verify($clients->find($client->clientId), (string) $client->secret),
        );
    }

    /**
     * @return iterable<string, array{\Closure(string, string): string, string}>
     */
    public static function refusedChanges(): iterable
    {
        yield 'a client id that no client has' => [
            static fn(string $confidential, string $public): string => Base64Url::encode(random_bytes(16)),
            'client_not_found',
        ];
        yield 'the client id of a client in the other case' => [
            static fn(string $confidential, string $public): string => strtoupper($confidential) === $confidential
                ? strtolower($confidential)
                : strtoupper($confidential),
            'client_not_found',
        ];
        yield 'a public client' => [static fn(string $confidential, string $public): string => $public, 'client_not_confidential'];
    }

    /**
     * @param \Closure(string, string): string $target
     */
    #[Test]
    #[DataProvider('refusedChanges')]
    public function it_should_refuse_to_change_the_secret_of_a_client_that_is_unknown_or_public(\Closure $target, string $reason): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $clock = self::clock();
        $confidential = self::register($clients, $clock, 'client_secret')->clientId;
        $public = self::register($clients, $clock, 'none')->clientId;
        $secretHash = $clients->find($confidential)?->secretHash;
        $handler = self::handler($clients);
        $clientId = $target($confidential, $public);

        // WHEN
        $refusal = self::captureRefusalOf(static fn() => $handler(new ChangeClientSecretCommand($clientId)), ClientRefusedException::class);

        // THEN
        self::assertSame($reason, $refusal->reason);
        self::assertSame($secretHash, $clients->find($confidential)?->secretHash);
        self::assertNull($clients->find($public)?->secretHash);
    }

    #[Test]
    public function it_should_log_a_change_of_secret_as_a_warning(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $clientId = self::register($clients, self::clock(), 'client_secret')->clientId;
        $logs = new TestHandler();
        $handler = self::handler($clients, $logs);

        // WHEN
        $handler(new ChangeClientSecretCommand($clientId));

        // THEN
        self::assertCount(1, $logs->getRecords());
        $record = $logs->getRecords()[0];
        self::assertSame(Level::Warning, $record->level);
        self::assertSame(['client_id' => $clientId], $record->context);
    }

    /**
     * @return iterable<string, array{\Closure(string): string}>
     */
    public static function refusedChangesThatAreNotLogged(): iterable
    {
        yield 'a public client' => [static fn(string $public): string => $public];
        yield 'a client id that no client has' => [static fn(string $public): string => Base64Url::encode(random_bytes(16))];
    }

    /**
     * @param \Closure(string): string $target
     */
    #[Test]
    #[DataProvider('refusedChangesThatAreNotLogged')]
    public function it_should_log_nothing_when_it_refuses_a_change_of_secret(\Closure $target): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $public = self::register($clients, self::clock(), 'none')->clientId;
        $logs = new TestHandler();
        $handler = self::handler($clients, $logs);
        $clientId = $target($public);

        // WHEN
        self::captureRefusalOf(static fn() => $handler(new ChangeClientSecretCommand($clientId)), ClientRefusedException::class);

        // THEN
        self::assertSame([], $logs->getRecords());
    }

    private static function clock(): MockClock
    {
        return new MockClock(new \DateTimeImmutable('@' . self::T0));
    }

    private static function register(InMemoryClientStore $clients, MockClock $clock, string $method): RegisteredClient
    {
        return (new RegisterClientHandler($clients, $clock, new NullLogger()))(
            new RegisterClientCommand($method, 'Billing API'),
        );
    }

    private static function disable(InMemoryClientStore $clients, MockClock $clock, string $clientId): void
    {
        (new DisableClientHandler($clients, $clock, new NullLogger()))(new DisableClientCommand($clientId));
    }

    private static function handler(InMemoryClientStore $clients, TestHandler $logs = new TestHandler()): ChangeClientSecretHandler
    {
        return new ChangeClientSecretHandler($clients, new Logger('app', [$logs]));
    }
}
