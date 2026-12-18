<?php

declare(strict_types=1);

namespace App\Tests\Core\Application\Clients;

use App\Core\Application\Clients\ClientRefusedException;
use App\Core\Application\Clients\RegisterClientCommand;
use App\Core\Application\Clients\RegisterClientHandler;
use App\Core\Domain\Clients\AuthenticationMethod;
use App\Core\Domain\Jwt\Base64Url;
use App\Tests\Support\Jwt\RefusalCaptureTrait;
use App\Tests\TestDoubles\Core\Domain\Clients\InMemoryClientStore;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class RegisterClientHandlerTest extends TestCase
{
    use RefusalCaptureTrait;

    // 2026-12-18T09:30:00Z.
    private const int T0 = 1797586200;

    private const string CLIENT_ID_PATTERN = '/\A[A-Za-z0-9_-]{22}\z/';

    private const string SECRET_PATTERN = '/\A[A-Za-z0-9_-]{43}\z/';

    #[Test]
    public function it_should_register_a_confidential_client_and_keep_only_the_hash_of_its_secret(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $handler = self::handler($clients);

        // WHEN
        $registered = $handler(new RegisterClientCommand('client_secret', 'Facturation é€ – API'));

        // THEN
        self::assertMatchesRegularExpression(self::CLIENT_ID_PATTERN, $registered->clientId);
        self::assertSame(16, \strlen((string) Base64Url::decode($registered->clientId)));
        $secret = $registered->secret;
        self::assertNotNull($secret);
        self::assertMatchesRegularExpression(self::SECRET_PATTERN, $secret);
        self::assertSame(32, \strlen((string) Base64Url::decode($secret)));
        $stored = $clients->find($registered->clientId);
        self::assertNotNull($stored);
        self::assertSame($registered->clientId, $stored->clientId);
        self::assertSame('Facturation é€ – API', $stored->name);
        self::assertSame(AuthenticationMethod::ClientSecret, $stored->authenticationMethod);
        self::assertSame(self::T0, $stored->createdAt);
        self::assertNull($stored->disabledAt);
        self::assertSame(hash('sha256', $secret), $stored->secretHash);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', (string) $stored->secretHash);
    }

    #[Test]
    public function it_should_register_a_public_client_without_a_secret(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $handler = self::handler($clients);

        // WHEN
        $registered = $handler(new RegisterClientCommand('none', 'Mobile app'));

        // THEN
        self::assertMatchesRegularExpression(self::CLIENT_ID_PATTERN, $registered->clientId);
        self::assertNull($registered->secret);
        $stored = $clients->find($registered->clientId);
        self::assertNotNull($stored);
        self::assertSame(AuthenticationMethod::None, $stored->authenticationMethod);
        self::assertSame(self::T0, $stored->createdAt);
        self::assertNull($stored->disabledAt);
        self::assertNull($stored->secretHash);
    }

    #[Test]
    public function it_should_register_two_clients_with_the_same_name(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $handler = self::handler($clients);
        $first = $handler(new RegisterClientCommand('client_secret', 'Billing API'));

        // WHEN
        $second = $handler(new RegisterClientCommand('client_secret', 'Billing API'));

        // THEN
        self::assertNotSame($first->clientId, $second->clientId);
        self::assertNotSame($first->secret, $second->secret);
        self::assertMatchesRegularExpression(self::CLIENT_ID_PATTERN, $first->clientId);
        self::assertMatchesRegularExpression(self::CLIENT_ID_PATTERN, $second->clientId);
        self::assertMatchesRegularExpression(self::SECRET_PATTERN, (string) $first->secret);
        self::assertMatchesRegularExpression(self::SECRET_PATTERN, (string) $second->secret);
        self::assertCount(2, $clients);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownAuthenticationMethods(): iterable
    {
        yield 'client_secret_basic' => ['client_secret_basic'];
        yield 'client_secret_post' => ['client_secret_post'];
        yield 'private_key_jwt' => ['private_key_jwt'];
        yield 'None' => ['None'];
        yield 'trailing space' => ['client_secret '];
        yield 'empty' => [''];
    }

    #[Test]
    #[DataProvider('unknownAuthenticationMethods')]
    public function it_should_refuse_an_authentication_method_that_does_not_exist(string $method): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $handler = self::handler($clients);

        // WHEN
        $refusal = self::captureClientRefusal(static fn() => $handler(new RegisterClientCommand($method, 'Billing API')));

        // THEN
        self::assertSame('unsupported_authentication_method', $refusal->reason);
        self::assertCount(0, $clients);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNames(): iterable
    {
        yield 'empty' => [''];
        yield '256 characters' => [str_repeat('é', 256)];
        yield 'line feed' => ["a\nb"];
        yield 'trailing line feed' => ["a\n"];
        yield 'null character' => ["a\0b"];
        yield 'tabulation' => ["a\tb"];
        yield 'delete' => ["a\x7Fb"];
        yield 'next line' => ["a\u{85}b"];
        yield 'line separator' => ["a\u{2028}b"];
        yield 'paragraph separator' => ["a\u{2029}b"];
        yield 'invalid UTF-8' => ["a\xFF"];
    }

    #[Test]
    #[DataProvider('invalidNames')]
    public function it_should_refuse_an_invalid_name(string $name): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $handler = self::handler($clients);

        // WHEN
        $refusal = self::captureClientRefusal(static fn() => $handler(new RegisterClientCommand('none', $name)));

        // THEN
        self::assertSame('invalid_client_name', $refusal->reason);
        self::assertCount(0, $clients);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function namesAtTheLimit(): iterable
    {
        yield 'one character' => ['a'];
        yield '255 characters' => [str_repeat('é', 255)];
        yield 'three spaces' => ['   '];
        yield 'surrounding spaces' => [' Billing API '];
    }

    #[Test]
    #[DataProvider('namesAtTheLimit')]
    public function it_should_keep_a_name_at_the_limit_byte_for_byte(string $name): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $handler = self::handler($clients);

        // WHEN
        $registered = $handler(new RegisterClientCommand('none', $name));

        // THEN
        self::assertSame($name, $clients->find($registered->clientId)?->name);
    }

    #[Test]
    public function it_should_check_the_authentication_method_before_the_name(): void
    {
        // GIVEN
        $handler = self::handler(new InMemoryClientStore());

        // WHEN
        $refusal = self::captureClientRefusal(static fn() => $handler(new RegisterClientCommand('basic', '')));

        // THEN
        self::assertSame('unsupported_authentication_method', $refusal->reason);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function authenticationMethods(): iterable
    {
        yield 'confidential client' => ['client_secret'];
        yield 'public client' => ['none'];
    }

    #[Test]
    #[DataProvider('authenticationMethods')]
    public function it_should_log_the_registration_of_a_client(string $method): void
    {
        // GIVEN
        $logs = new TestHandler();
        $handler = self::handler(new InMemoryClientStore(), $logs);
        $handler(new RegisterClientCommand('client_secret', 'Billing API'));
        $logs->clear();

        // WHEN
        $registered = $handler(new RegisterClientCommand($method, 'Billing API'));

        // THEN
        self::assertCount(1, $logs->getRecords());
        $record = $logs->getRecords()[0];
        self::assertSame(Level::Info, $record->level);
        self::assertSame(['client_id' => $registered->clientId, 'authentication_method' => $method], $record->context);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedRegistrations(): iterable
    {
        yield 'unknown method' => ['basic', 'Billing API'];
        yield 'empty name' => ['none', ''];
    }

    #[Test]
    #[DataProvider('refusedRegistrations')]
    public function it_should_log_nothing_when_it_refuses_a_registration(string $method, string $name): void
    {
        // GIVEN
        $logs = new TestHandler();
        $handler = self::handler(new InMemoryClientStore(), $logs);

        // WHEN
        self::captureClientRefusal(static fn() => $handler(new RegisterClientCommand($method, $name)));

        // THEN
        self::assertSame([], $logs->getRecords());
    }

    #[Test]
    public function it_should_keep_the_message_of_the_refusal_of_the_domain(): void
    {
        // GIVEN
        $handler = self::handler(new InMemoryClientStore());
        $domainRefusal = self::captureRefusal(static fn() => AuthenticationMethod::named('basic'));

        // WHEN
        $refusal = self::captureClientRefusal(static fn() => $handler(new RegisterClientCommand('basic', 'Billing API')));

        // THEN
        self::assertSame($domainRefusal->getMessage(), $refusal->getMessage());
    }

    private static function handler(InMemoryClientStore $clients, TestHandler $logs = new TestHandler()): RegisterClientHandler
    {
        return new RegisterClientHandler(
            $clients,
            new MockClock(new \DateTimeImmutable('@' . self::T0)),
            new Logger('app', [$logs]),
        );
    }

    private static function captureClientRefusal(callable $action): ClientRefusedException
    {
        return self::captureRefusalOf($action, ClientRefusedException::class);
    }
}
