<?php

declare(strict_types=1);

namespace App\Tests\Core\Application\Clients;

use App\Core\Application\Clients\ClientRefusedException;
use App\Core\Application\Clients\DisableClientCommand;
use App\Core\Application\Clients\DisableClientHandler;
use App\Core\Application\Clients\EnableClientCommand;
use App\Core\Application\Clients\EnableClientHandler;
use App\Core\Application\Clients\RegisterClientCommand;
use App\Core\Application\Clients\RegisterClientHandler;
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

final class DisableClientHandlerTest extends TestCase
{
    use RefusalCaptureTrait;

    // 2026-12-18T09:30:00Z.
    private const int T0 = 1797586200;

    #[Test]
    public function it_should_disable_an_active_client_at_the_current_instant(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $clock = self::clock();
        $clientId = self::register($clients, $clock);
        $before = (array) $clients->find($clientId);
        $clock->sleep(60);
        $handler = self::handler($clients, $clock);

        // WHEN
        $handler(new DisableClientCommand($clientId));

        // THEN
        $stored = $clients->find($clientId);
        self::assertNotNull($stored);
        self::assertSame(ClientState::Disabled, $stored->state());
        self::assertSame(array_replace($before, ['disabledAt' => self::T0 + 60]), (array) $stored);
    }

    #[Test]
    public function it_should_refuse_the_secret_of_a_disabled_client_and_accept_it_again_once_enabled(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $clock = self::clock();
        $register = new RegisterClientHandler($clients, $clock, new NullLogger());
        $client = $register(new RegisterClientCommand('client_secret', 'Billing API'));
        $other = $register(new RegisterClientCommand('client_secret', 'Reporting API'));
        $before = (array) $clients->find($client->clientId);
        $clock->sleep(60);
        self::handler($clients, $clock)(new DisableClientCommand($client->clientId));
        self::assertSame(array_replace($before, ['disabledAt' => self::T0 + 60]), (array) $clients->find($client->clientId));
        self::assertSame(
            SecretVerification::DisabledClient,
            ClientSecret::verify($clients->find($client->clientId), (string) $client->secret),
        );
        self::assertSame(ClientState::Active, $clients->find($other->clientId)?->state());
        self::assertSame(
            SecretVerification::Valid,
            ClientSecret::verify($clients->find($other->clientId), (string) $other->secret),
        );
        $clock->sleep(60);
        $enable = new EnableClientHandler($clients, new NullLogger());

        // WHEN
        $enable(new EnableClientCommand($client->clientId));

        // THEN
        self::assertSame($before, (array) $clients->find($client->clientId));
        self::assertSame(
            SecretVerification::Valid,
            ClientSecret::verify($clients->find($client->clientId), (string) $client->secret),
        );
    }

    /**
     * @return iterable<string, array{\Closure(string, string): string, string}>
     */
    public static function refusedDeactivations(): iterable
    {
        yield 'a disabled client' => [static fn(string $active, string $disabled): string => $disabled, 'client_already_disabled'];
        yield 'a client id that no client has' => [
            static fn(string $active, string $disabled): string => Base64Url::encode(random_bytes(16)),
            'client_not_found',
        ];
        yield 'the client id of a client in the other case' => [
            static fn(string $active, string $disabled): string => strtoupper($active) === $active ? strtolower($active) : strtoupper($active),
            'client_not_found',
        ];
    }

    /**
     * @param \Closure(string, string): string $target
     */
    #[Test]
    #[DataProvider('refusedDeactivations')]
    public function it_should_refuse_to_disable_a_client_that_is_unknown_or_already_disabled(\Closure $target, string $reason): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $clock = self::clock();
        $active = self::register($clients, $clock);
        $disabled = self::register($clients, $clock);
        $handler = self::handler($clients, $clock);
        $handler(new DisableClientCommand($disabled));
        $clock->sleep(60);
        $clientId = $target($active, $disabled);

        // WHEN
        $refusal = self::captureRefusalOf(static fn() => $handler(new DisableClientCommand($clientId)), ClientRefusedException::class);

        // THEN
        self::assertSame($reason, $refusal->reason);
        self::assertSame(ClientState::Active, $clients->find($active)?->state());
        self::assertSame(self::T0, $clients->find($disabled)?->disabledAt);
    }

    #[Test]
    public function it_should_log_a_deactivation_as_a_warning(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $clock = self::clock();
        $clientId = self::register($clients, $clock);
        $logs = new TestHandler();
        $handler = self::handler($clients, $clock, $logs);

        // WHEN
        $handler(new DisableClientCommand($clientId));

        // THEN
        self::assertCount(1, $logs->getRecords());
        $record = $logs->getRecords()[0];
        self::assertSame(Level::Warning, $record->level);
        self::assertSame(['client_id' => $clientId], $record->context);
    }

    #[Test]
    public function it_should_log_nothing_when_it_refuses_a_deactivation(): void
    {
        // GIVEN
        $logs = new TestHandler();
        $handler = self::handler(new InMemoryClientStore(), self::clock(), $logs);
        $clientId = Base64Url::encode(random_bytes(16));

        // WHEN
        self::captureRefusalOf(static fn() => $handler(new DisableClientCommand($clientId)), ClientRefusedException::class);

        // THEN
        self::assertSame([], $logs->getRecords());
    }

    private static function clock(): MockClock
    {
        return new MockClock(new \DateTimeImmutable('@' . self::T0));
    }

    private static function register(InMemoryClientStore $clients, MockClock $clock): string
    {
        return (new RegisterClientHandler($clients, $clock, new NullLogger()))(
            new RegisterClientCommand('client_secret', 'Billing API'),
        )->clientId;
    }

    private static function handler(InMemoryClientStore $clients, MockClock $clock, TestHandler $logs = new TestHandler()): DisableClientHandler
    {
        return new DisableClientHandler($clients, $clock, new Logger('app', [$logs]));
    }
}
