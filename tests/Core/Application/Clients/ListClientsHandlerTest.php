<?php

declare(strict_types=1);

namespace App\Tests\Core\Application\Clients;

use App\Core\Application\Clients\DisableClientCommand;
use App\Core\Application\Clients\DisableClientHandler;
use App\Core\Application\Clients\ListClientsHandler;
use App\Core\Application\Clients\ListClientsQuery;
use App\Core\Application\Clients\ListedClient;
use App\Core\Application\Clients\RegisterClientCommand;
use App\Core\Application\Clients\RegisterClientHandler;
use App\Tests\TestDoubles\Core\Domain\Clients\InMemoryClientStore;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class ListClientsHandlerTest extends TestCase
{
    // 2026-12-18T09:30:00Z.
    private const int T0 = 1797586200;

    #[Test]
    public function it_should_list_each_client_in_the_order_of_creation(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $clock = self::clock();
        $billing = self::register($clients, $clock, 'client_secret', 'Billing API');
        $clock->sleep(10);
        $mobile = self::register($clients, $clock, 'none', 'Mobile app');
        $clock->sleep(10);
        $disabled = self::register($clients, $clock, 'client_secret', 'Billing API');
        (new DisableClientHandler($clients, $clock, new NullLogger()))(new DisableClientCommand($disabled));
        $handler = new ListClientsHandler($clients);

        // WHEN
        $listed = $handler(new ListClientsQuery());

        // THEN
        self::assertEquals([
            new ListedClient($billing, 'Billing API', 'client_secret', 'active', self::T0),
            new ListedClient($mobile, 'Mobile app', 'none', 'active', self::T0 + 10),
            new ListedClient($disabled, 'Billing API', 'client_secret', 'disabled', self::T0 + 20),
        ], $listed);
        self::assertSame(
            ['clientId', 'name', 'authenticationMethod', 'state', 'createdAt'],
            array_keys(get_object_vars($listed[0])),
        );
    }

    #[Test]
    public function it_should_list_clients_registered_at_the_same_instant_by_client_id(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $clock = self::clock();
        $ids = [
            self::register($clients, $clock, 'client_secret', 'Billing API'),
            self::register($clients, $clock, 'none', 'Mobile app'),
        ];
        sort($ids, \SORT_STRING);
        $handler = new ListClientsHandler($clients);

        // WHEN
        $listed = $handler(new ListClientsQuery());

        // THEN
        self::assertSame($ids, array_map(static fn(ListedClient $client): string => $client->clientId, $listed));
    }

    #[Test]
    public function it_should_list_nothing_without_clients(): void
    {
        // GIVEN
        $handler = new ListClientsHandler(new InMemoryClientStore());

        // WHEN
        $listed = $handler(new ListClientsQuery());

        // THEN
        self::assertSame([], $listed);
    }

    private static function clock(): MockClock
    {
        return new MockClock(new \DateTimeImmutable('@' . self::T0));
    }

    private static function register(InMemoryClientStore $clients, MockClock $clock, string $authenticationMethod, string $name): string
    {
        return (new RegisterClientHandler($clients, $clock, new NullLogger()))(
            new RegisterClientCommand($authenticationMethod, $name),
        )->clientId;
    }
}
