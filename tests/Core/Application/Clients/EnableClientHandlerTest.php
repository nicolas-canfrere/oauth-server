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
use App\Core\Domain\Clients\AuthenticationMethod;
use App\Core\Domain\Clients\ClientState;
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

final class EnableClientHandlerTest extends TestCase
{
    use RefusalCaptureTrait;

    // 2026-12-18T09:30:00Z.
    private const int T0 = 1797586200;

    #[Test]
    public function it_should_enable_a_disabled_client_and_keep_its_secret_hash(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $clock = self::clock();
        $clientId = self::register($clients, $clock, 'client_secret');
        $before = (array) $clients->find($clientId);
        $clock->sleep(60);
        self::disable($clients, $clock, $clientId);
        $clock->sleep(60);
        $handler = self::handler($clients);

        // WHEN
        $handler(new EnableClientCommand($clientId));

        // THEN
        $stored = $clients->find($clientId);
        self::assertNotNull($stored);
        self::assertNull($stored->disabledAt);
        self::assertSame(ClientState::Active, $stored->state());
        self::assertSame($before, (array) $stored);
    }

    #[Test]
    public function it_should_disable_then_enable_a_public_client(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $clock = self::clock();
        $clientId = self::register($clients, $clock, 'none');
        self::disable($clients, $clock, $clientId);
        $handler = self::handler($clients);

        // WHEN
        $handler(new EnableClientCommand($clientId));

        // THEN
        $stored = $clients->find($clientId);
        self::assertNotNull($stored);
        self::assertSame(ClientState::Active, $stored->state());
        self::assertSame(AuthenticationMethod::None, $stored->authenticationMethod);
        self::assertNull($stored->secretHash);
    }

    /**
     * @return iterable<string, array{\Closure(string): string, string}>
     */
    public static function refusedReactivations(): iterable
    {
        yield 'an active client' => [static fn(string $active): string => $active, 'client_already_active'];
        yield 'a client id that no client has' => [
            static fn(string $active): string => Base64Url::encode(random_bytes(16)),
            'client_not_found',
        ];
    }

    /**
     * @param \Closure(string): string $target
     */
    #[Test]
    #[DataProvider('refusedReactivations')]
    public function it_should_refuse_to_enable_a_client_that_is_unknown_or_already_active(\Closure $target, string $reason): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $clock = self::clock();
        $active = self::register($clients, $clock, 'client_secret');
        $disabled = self::register($clients, $clock, 'client_secret');
        self::disable($clients, $clock, $disabled);
        $clock->sleep(60);
        $handler = self::handler($clients);
        $clientId = $target($active);

        // WHEN
        $refusal = self::captureRefusalOf(static fn() => $handler(new EnableClientCommand($clientId)), ClientRefusedException::class);

        // THEN
        self::assertSame($reason, $refusal->reason);
        self::assertSame(ClientState::Active, $clients->find($active)?->state());
        self::assertSame(self::T0, $clients->find($disabled)?->disabledAt);
    }

    #[Test]
    public function it_should_log_a_reactivation_as_an_info(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $clock = self::clock();
        $clientId = self::register($clients, $clock, 'client_secret');
        self::disable($clients, $clock, $clientId);
        $logs = new TestHandler();
        $handler = self::handler($clients, $logs);

        // WHEN
        $handler(new EnableClientCommand($clientId));

        // THEN
        self::assertCount(1, $logs->getRecords());
        $record = $logs->getRecords()[0];
        self::assertSame(Level::Info, $record->level);
        self::assertSame(['client_id' => $clientId], $record->context);
    }

    #[Test]
    public function it_should_log_nothing_when_it_refuses_a_reactivation(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $clientId = self::register($clients, self::clock(), 'client_secret');
        $logs = new TestHandler();
        $handler = self::handler($clients, $logs);

        // WHEN
        self::captureRefusalOf(static fn() => $handler(new EnableClientCommand($clientId)), ClientRefusedException::class);

        // THEN
        self::assertSame([], $logs->getRecords());
    }

    private static function clock(): MockClock
    {
        return new MockClock(new \DateTimeImmutable('@' . self::T0));
    }

    private static function register(InMemoryClientStore $clients, MockClock $clock, string $method): string
    {
        return (new RegisterClientHandler($clients, $clock, new NullLogger()))(
            new RegisterClientCommand($method, 'Billing API'),
        )->clientId;
    }

    private static function disable(InMemoryClientStore $clients, MockClock $clock, string $clientId): void
    {
        (new DisableClientHandler($clients, $clock, new NullLogger()))(new DisableClientCommand($clientId));
    }

    private static function handler(InMemoryClientStore $clients, TestHandler $logs = new TestHandler()): EnableClientHandler
    {
        return new EnableClientHandler($clients, new Logger('app', [$logs]));
    }
}
