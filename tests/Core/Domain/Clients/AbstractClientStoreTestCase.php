<?php

declare(strict_types=1);

namespace App\Tests\Core\Domain\Clients;

use App\Core\Domain\Clients\AuthenticationMethod;
use App\Core\Domain\Clients\Client;
use App\Core\Domain\Clients\ClientChange;
use App\Core\Domain\Clients\ClientStoreInterface;
use App\Core\Domain\Jwt\Base64Url;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The behaviour of the client store port, which its in-memory double and its PostgreSQL adapter share.
 */
abstract class AbstractClientStoreTestCase extends KernelTestCase
{
    // 2026-12-18T09:30:00Z.
    private const int T0 = 1797586200;

    /**
     * @return iterable<string, array{AuthenticationMethod, ?int}>
     */
    public static function methodsAndStates(): iterable
    {
        yield 'confidential and active' => [AuthenticationMethod::ClientSecret, null];
        yield 'confidential and disabled' => [AuthenticationMethod::ClientSecret, self::T0 + 60];
        yield 'public and active' => [AuthenticationMethod::None, null];
        yield 'public and disabled' => [AuthenticationMethod::None, self::T0 + 60];
    }

    /**
     * @return iterable<string, array{\Closure(string): string}>
     */
    public static function stringsThatAreNotAClientId(): iterable
    {
        yield 'the empty string' => [static fn(string $clientId): string => ''];
        yield 'a very long string' => [static fn(string $clientId): string => str_repeat('a', 10_000)];
        yield 'a known client id followed by a padding character' => [static fn(string $clientId): string => $clientId . '='];
        yield 'bytes that are not UTF-8' => [static fn(string $clientId): string => "\xFF"];
    }

    #[Test]
    #[DataProvider('methodsAndStates')]
    public function it_should_return_a_client_that_was_added(AuthenticationMethod $authenticationMethod, ?int $disabledAt): void
    {
        // GIVEN
        $store = $this->createStore();
        $client = self::client($authenticationMethod, $disabledAt);
        $store->add($client);

        // WHEN
        $found = $store->find($client->clientId);

        // THEN
        self::assertInstanceOf(Client::class, $found);
        self::assertSame((array) $client, (array) $found);
    }

    #[Test]
    public function it_should_return_nothing_for_an_unknown_client_id(): void
    {
        // GIVEN
        $store = $this->createStore();
        $store->add(self::client(AuthenticationMethod::ClientSecret, null));

        // WHEN
        $found = $store->find(self::freshClientId());

        // THEN
        self::assertNull($found);
    }

    /**
     * @param \Closure(string): string $malformed
     */
    #[Test]
    #[DataProvider('stringsThatAreNotAClientId')]
    public function it_should_return_nothing_for_a_string_that_is_not_a_client_id(\Closure $malformed): void
    {
        // GIVEN
        $store = $this->createStore();
        $client = self::client(AuthenticationMethod::ClientSecret, null);
        $store->add($client);

        // WHEN
        $found = $store->find($malformed($client->clientId));

        // THEN
        self::assertNull($found);
    }

    /**
     * @return iterable<string, array{AuthenticationMethod}>
     */
    public static function methods(): iterable
    {
        yield 'confidential' => [AuthenticationMethod::ClientSecret];
        yield 'public' => [AuthenticationMethod::None];
    }

    #[Test]
    #[DataProvider('methods')]
    public function it_should_disable_an_active_client_and_change_nothing_else(AuthenticationMethod $authenticationMethod): void
    {
        // GIVEN
        $store = $this->createStore();
        $client = self::client($authenticationMethod, null);
        $other = self::client(AuthenticationMethod::ClientSecret, null);
        $store->add($client);
        $store->add($other);

        // WHEN
        $change = $store->disable($client->clientId, self::T0 + 60);

        // THEN
        self::assertSame(ClientChange::Applied, $change);
        self::assertSame(array_replace((array) $client, ['disabledAt' => self::T0 + 60]), (array) $store->find($client->clientId));
        self::assertSame((array) $other, (array) $store->find($other->clientId));
    }

    #[Test]
    public function it_should_not_disable_a_client_that_is_unknown_or_already_disabled(): void
    {
        // GIVEN
        $store = $this->createStore();
        $client = self::client(AuthenticationMethod::ClientSecret, self::T0 + 60);
        $other = self::client(AuthenticationMethod::ClientSecret, null);
        $store->add($client);
        $store->add($other);

        // WHEN
        $changes = [
            $store->disable(self::freshClientId(), self::T0 + 120),
            $store->disable($client->clientId, self::T0 + 120),
        ];

        // THEN
        self::assertSame([ClientChange::ClientNotFound, ClientChange::NotApplicable], $changes);
        self::assertSame((array) $client, (array) $store->find($client->clientId));
        self::assertSame((array) $other, (array) $store->find($other->clientId));
    }

    #[Test]
    #[DataProvider('methods')]
    public function it_should_enable_a_disabled_client_and_change_nothing_else(AuthenticationMethod $authenticationMethod): void
    {
        // GIVEN
        $store = $this->createStore();
        $client = self::client($authenticationMethod, self::T0 + 60);
        $other = self::client(AuthenticationMethod::ClientSecret, null);
        $store->add($client);
        $store->add($other);

        // WHEN
        $change = $store->enable($client->clientId);

        // THEN
        self::assertSame(ClientChange::Applied, $change);
        self::assertSame(array_replace((array) $client, ['disabledAt' => null]), (array) $store->find($client->clientId));
        self::assertSame((array) $other, (array) $store->find($other->clientId));
    }

    #[Test]
    public function it_should_not_enable_a_client_that_is_unknown_or_already_active(): void
    {
        // GIVEN
        $store = $this->createStore();
        $client = self::client(AuthenticationMethod::ClientSecret, null);
        $other = self::client(AuthenticationMethod::ClientSecret, null);
        $store->add($client);
        $store->add($other);

        // WHEN
        $changes = [$store->enable(self::freshClientId()), $store->enable($client->clientId)];

        // THEN
        self::assertSame([ClientChange::ClientNotFound, ClientChange::NotApplicable], $changes);
        self::assertSame((array) $client, (array) $store->find($client->clientId));
        self::assertSame((array) $other, (array) $store->find($other->clientId));
    }

    /**
     * @return iterable<string, array{?int}>
     */
    public static function states(): iterable
    {
        yield 'active' => [null];
        yield 'disabled' => [self::T0 + 60];
    }

    #[Test]
    #[DataProvider('states')]
    public function it_should_replace_the_secret_hash_of_a_confidential_client_and_change_nothing_else(?int $disabledAt): void
    {
        // GIVEN
        $store = $this->createStore();
        $client = self::client(AuthenticationMethod::ClientSecret, $disabledAt);
        $other = self::client(AuthenticationMethod::ClientSecret, null);
        $store->add($client);
        $store->add($other);
        $secretHash = hash('sha256', random_bytes(32));

        // WHEN
        $change = $store->replaceSecretHash($client->clientId, $secretHash);

        // THEN
        self::assertSame(ClientChange::Applied, $change);
        self::assertSame(array_replace((array) $client, ['secretHash' => $secretHash]), (array) $store->find($client->clientId));
        self::assertSame((array) $other, (array) $store->find($other->clientId));
    }

    #[Test]
    public function it_should_not_replace_the_secret_hash_of_a_client_that_is_unknown_or_public(): void
    {
        // GIVEN
        $store = $this->createStore();
        $client = self::client(AuthenticationMethod::None, null);
        $other = self::client(AuthenticationMethod::ClientSecret, null);
        $store->add($client);
        $store->add($other);
        $secretHash = hash('sha256', random_bytes(32));

        // WHEN
        $changes = [
            $store->replaceSecretHash(self::freshClientId(), $secretHash),
            $store->replaceSecretHash($client->clientId, $secretHash),
        ];

        // THEN
        self::assertSame([ClientChange::ClientNotFound, ClientChange::NotApplicable], $changes);
        self::assertSame((array) $client, (array) $store->find($client->clientId));
        self::assertSame((array) $other, (array) $store->find($other->clientId));
    }

    /**
     * @param \Closure(string): string $malformed
     */
    #[Test]
    #[DataProvider('stringsThatAreNotAClientId')]
    public function it_should_find_no_client_to_change_for_a_string_that_is_not_a_client_id(\Closure $malformed): void
    {
        // GIVEN
        $store = $this->createStore();
        $client = self::client(AuthenticationMethod::ClientSecret, null);
        $store->add($client);

        // WHEN
        $changes = [
            $store->disable($malformed($client->clientId), self::T0 + 60),
            $store->enable($malformed($client->clientId)),
            $store->replaceSecretHash($malformed($client->clientId), hash('sha256', random_bytes(32))),
        ];

        // THEN
        self::assertSame([ClientChange::ClientNotFound, ClientChange::ClientNotFound, ClientChange::ClientNotFound], $changes);
        self::assertSame((array) $client, (array) $store->find($client->clientId));
    }

    #[Test]
    public function it_should_return_all_clients_by_creation_instant_then_client_id(): void
    {
        // GIVEN
        $store = $this->createStore();
        $empty = $store->all();
        // A lower case letter comes after an upper case one byte by byte, but before it in a linguistic order.
        $prefix = substr(self::freshClientId(), 0, 21);
        $later = self::clientCreatedAt($prefix . '-', self::T0 + 1, AuthenticationMethod::ClientSecret, null);
        $lowerCase = self::clientCreatedAt($prefix . 'a', self::T0, AuthenticationMethod::None, null);
        $upperCase = self::clientCreatedAt($prefix . 'B', self::T0, AuthenticationMethod::ClientSecret, self::T0 + 60);
        $earlier = self::clientCreatedAt($prefix . 'z', self::T0 - 1, AuthenticationMethod::ClientSecret, null);
        foreach ([$later, $lowerCase, $upperCase, $earlier] as $client) {
            $store->add($client);
        }

        // WHEN
        $all = $store->all();

        // THEN
        self::assertSame([], $empty);
        self::assertSame(
            array_map(static fn(Client $client): array => (array) $client, [$earlier, $upperCase, $lowerCase, $later]),
            array_map(static fn(Client $client): array => (array) $client, $all),
        );
    }

    abstract protected function createStore(): ClientStoreInterface;

    private static function client(AuthenticationMethod $authenticationMethod, ?int $disabledAt): Client
    {
        return self::clientCreatedAt(self::freshClientId(), self::T0, $authenticationMethod, $disabledAt);
    }

    private static function clientCreatedAt(
        string $clientId,
        int $createdAt,
        AuthenticationMethod $authenticationMethod,
        ?int $disabledAt,
    ): Client {
        return new Client(
            $clientId,
            'Facturation é€ – API',
            $authenticationMethod,
            $authenticationMethod === AuthenticationMethod::ClientSecret ? hash('sha256', random_bytes(32)) : null,
            $createdAt,
            $disabledAt,
        );
    }

    private static function freshClientId(): string
    {
        return Base64Url::encode(random_bytes(16));
    }
}
