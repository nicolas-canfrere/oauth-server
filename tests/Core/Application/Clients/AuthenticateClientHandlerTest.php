<?php

declare(strict_types=1);

namespace App\Tests\Core\Application\Clients;

use App\Core\Application\Clients\AuthenticateClientCommand;
use App\Core\Application\Clients\AuthenticateClientHandler;
use App\Core\Application\Clients\ChangeClientSecretCommand;
use App\Core\Application\Clients\ChangeClientSecretHandler;
use App\Core\Application\Clients\ClientRefusedException;
use App\Core\Application\Clients\DisableClientCommand;
use App\Core\Application\Clients\DisableClientHandler;
use App\Core\Application\Clients\RegisterClientCommand;
use App\Core\Application\Clients\RegisterClientHandler;
use App\Core\Domain\Clients\ClientSecret;
use App\Core\Domain\Jwt\Base64Url;
use App\Tests\Support\Jwt\RefusalCaptureTrait;
use App\Tests\TestDoubles\Core\Domain\Clients\InMemoryAuthenticationFailureCounter;
use App\Tests\TestDoubles\Core\Domain\Clients\InMemoryClientStore;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class AuthenticateClientHandlerTest extends TestCase
{
    use RefusalCaptureTrait;

    private const int T0 = 1797586200;

    private const string IP_ADDRESS = '192.0.2.1';

    #[Test]
    public function it_should_identify_a_confidential_client_that_presents_its_secret(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $logs = new TestHandler();
        [$confidentialId, $secret] = self::registerClient($clients, 'client_secret');

        // WHEN
        $identified = self::handler($clients, $logs)(new AuthenticateClientCommand($confidentialId, $secret, self::IP_ADDRESS));

        // THEN
        self::assertSame($confidentialId, $identified->clientId);
        self::assertTrue($identified->authenticated);
        self::assertCount(0, $logs->getRecords());
    }

    #[Test]
    public function it_should_identify_a_public_client_that_presents_no_secret(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $logs = new TestHandler();
        [$publicId] = self::registerClient($clients, 'none');

        // WHEN
        $identified = self::handler($clients, $logs)(new AuthenticateClientCommand($publicId, null, self::IP_ADDRESS));

        // THEN
        self::assertSame($publicId, $identified->clientId);
        self::assertFalse($identified->authenticated);
        self::assertCount(0, $logs->getRecords());
    }

    /**
     * @return iterable<string, array{string, ?string, string}>
     */
    public static function failedAuthentications(): iterable
    {
        yield 'unknown client' => ['unknown', 'confidential', 'unknown_client'];
        yield 'wrong secret' => ['confidential', 'other', 'wrong_secret'];
        yield 'secret that was changed' => ['changed', 'old', 'wrong_secret'];
        yield 'disabled confidential client with its secret' => ['disabled', 'confidential', 'disabled_client'];
        yield 'confidential client without secret' => ['confidential', null, 'missing_secret'];
        yield 'disabled confidential client without secret' => ['disabled', null, 'disabled_client'];
        yield 'public client with a secret' => ['public', 'confidential', 'unexpected_secret'];
        yield 'disabled public client with a secret' => ['disabledPublic', 'confidential', 'unexpected_secret'];
        yield 'disabled public client without secret' => ['disabledPublic', null, 'disabled_client'];
    }

    #[Test]
    #[DataProvider('failedAuthentications')]
    public function it_should_refuse_an_authentication_and_log_its_cause(string $situation, ?string $secretKey, string $cause): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $logs = new TestHandler();
        $handler = self::handler($clients, $logs);
        [$confidentialId, $confidentialSecret] = self::registerClient($clients, 'client_secret');
        [$changedId, $oldSecret] = self::registerClient($clients, 'client_secret');
        self::changeSecret($clients, $changedId);
        [$disabledId] = self::registerClient($clients, 'client_secret');
        self::disable($clients, $disabledId);
        [$publicId] = self::registerClient($clients, 'none');
        [$disabledPublicId] = self::registerClient($clients, 'none');
        self::disable($clients, $disabledPublicId);
        $clientId = match ($situation) {
            'unknown' => Base64Url::encode(random_bytes(16)),
            'confidential' => $confidentialId,
            'changed' => $changedId,
            'disabled' => $disabledId,
            'public' => $publicId,
            default => $disabledPublicId,
        };
        $secret = match ($secretKey) {
            null => null,
            'confidential' => $confidentialSecret,
            'old' => $oldSecret,
            default => ClientSecret::generate(),
        };
        $logs->clear();

        // WHEN
        $refusal = self::captureRefusalOf(
            static fn() => $handler(new AuthenticateClientCommand($clientId, $secret, self::IP_ADDRESS)),
            ClientRefusedException::class,
        );

        // THEN
        self::assertSame('client_authentication_failed', $refusal->reason);
        self::assertStringNotContainsString($cause, $refusal->getMessage());
        self::assertCount(1, $logs->getRecords());
        $record = $logs->getRecords()[0];
        self::assertSame(Level::Notice, $record->level);
        self::assertSame(['cause' => $cause, 'client_id' => $clientId, 'ip_address' => self::IP_ADDRESS], $record->context);
        if ($secret !== null) {
            self::assertStringNotContainsString($secret, $refusal->getMessage());
            self::assertStringNotContainsString($secret, $record->message);
            self::assertStringNotContainsString($secret, print_r($record->context, true));
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function clientIdsThatAreNotWellFormed(): iterable
    {
        yield 'too short' => ['abc'];
        yield 'a hundred thousand characters' => [str_repeat('a', 100000)];
        yield 'a null byte after a client_id' => ["CONFIDENTIAL\0"];
    }

    #[Test]
    #[DataProvider('clientIdsThatAreNotWellFormed')]
    public function it_should_log_no_client_id_that_is_not_well_formed(string $presentedClientId): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $logs = new TestHandler();
        [$confidentialId] = self::registerClient($clients, 'client_secret');
        $handler = self::handler($clients, $logs);
        $logs->clear();
        $clientId = str_replace('CONFIDENTIAL', $confidentialId, $presentedClientId);

        // WHEN
        $refusal = self::captureRefusalOf(
            static fn() => $handler(new AuthenticateClientCommand($clientId, 'x', self::IP_ADDRESS)),
            ClientRefusedException::class,
        );

        // THEN
        self::assertSame('client_authentication_failed', $refusal->reason);
        self::assertCount(1, $logs->getRecords());
        $record = $logs->getRecords()[0];
        self::assertSame(Level::Notice, $record->level);
        self::assertSame(['cause' => 'unknown_client', 'client_id' => null, 'ip_address' => self::IP_ADDRESS], $record->context);
    }

    #[Test]
    public function it_should_refuse_an_unknown_client_that_presents_no_secret(): void
    {
        // GIVEN
        $logs = new TestHandler();
        $handler = self::handler(new InMemoryClientStore(), $logs);
        $clientId = Base64Url::encode(random_bytes(16));

        // WHEN
        $refusal = self::captureRefusalOf(
            static fn() => $handler(new AuthenticateClientCommand($clientId, null, self::IP_ADDRESS)),
            ClientRefusedException::class,
        );

        // THEN
        self::assertSame('client_authentication_failed', $refusal->reason);
        self::assertCount(1, $logs->getRecords());
        self::assertSame(
            ['cause' => 'unknown_client', 'client_id' => $clientId, 'ip_address' => self::IP_ADDRESS],
            $logs->getRecords()[0]->context,
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function throttledAuthentications(): iterable
    {
        yield 'wrong secret' => ['wrongSecret'];
        yield 'unknown client' => ['unknownClient'];
        yield 'disabled client' => ['disabledClient'];
        yield 'missing secret' => ['missingSecret'];
        yield 'unexpected secret' => ['unexpectedSecret'];
    }

    #[Test]
    #[DataProvider('throttledAuthentications')]
    public function it_should_block_a_couple_at_the_tenth_failure_whatever_the_cause(string $situation): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $logs = new TestHandler();
        $failures = new InMemoryAuthenticationFailureCounter();
        $clock = self::clock();
        $handler = self::handler($clients, $logs, $failures, $clock);
        [$confidentialId, $secret] = self::registerClient($clients, 'client_secret');
        [$disabledId] = self::registerClient($clients, 'client_secret');
        self::disable($clients, $disabledId);
        [$publicId] = self::registerClient($clients, 'none');
        [$clientId, $presentedSecret] = match ($situation) {
            'wrongSecret' => [$confidentialId, ClientSecret::generate()],
            'unknownClient' => [Base64Url::encode(random_bytes(16)), $secret],
            'disabledClient' => [$disabledId, $secret],
            'missingSecret' => [$confidentialId, null],
            default => [$publicId, $secret],
        };
        for ($attempt = 0; $attempt < 10; ++$attempt) {
            self::refusalOf($handler, $clientId, $presentedSecret);
            self::assertSame(Level::Notice, $logs->getRecords()[$attempt]->level);
        }
        $logs->clear();
        $clock->sleep(299);

        // WHEN
        $refusal = self::refusalOf($handler, $clientId, $presentedSecret);

        // THEN
        self::assertSame('client_authentication_failed', $refusal->reason);
        self::assertCount(1, $logs->getRecords());
        $record = $logs->getRecords()[0];
        self::assertSame(Level::Warning, $record->level);
        self::assertSame(['cause' => 'throttled', 'client_id' => $clientId, 'ip_address' => self::IP_ADDRESS], $record->context);
        self::assertSame(10, $failures->failures($clientId, self::IP_ADDRESS));
    }

    #[Test]
    public function it_should_refuse_the_right_secret_while_the_couple_is_blocked(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $logs = new TestHandler();
        $clock = self::clock();
        $handler = self::handler($clients, $logs, new InMemoryAuthenticationFailureCounter(), $clock);
        [$clientId, $secret] = self::registerClient($clients, 'client_secret');
        self::failTimes($handler, $clientId, 10);
        $logs->clear();
        $clock->sleep(299);

        // WHEN
        $refusal = self::refusalOf($handler, $clientId, $secret);

        // THEN
        self::assertSame('client_authentication_failed', $refusal->reason);
        self::assertCount(1, $logs->getRecords());
        self::assertSame(Level::Warning, $logs->getRecords()[0]->level);
        self::assertSame('throttled', $logs->getRecords()[0]->context['cause']);
    }

    #[Test]
    public function it_should_not_block_a_couple_before_the_tenth_failure(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $handler = self::handler($clients, new TestHandler());
        [$clientId, $secret] = self::registerClient($clients, 'client_secret');
        self::failTimes($handler, $clientId, 9);

        // WHEN
        $identified = $handler(new AuthenticateClientCommand($clientId, $secret, self::IP_ADDRESS));

        // THEN
        self::assertSame($clientId, $identified->clientId);
        self::assertTrue($identified->authenticated);
    }

    #[Test]
    public function it_should_identify_the_client_again_once_the_window_is_over(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $failures = new InMemoryAuthenticationFailureCounter();
        $clock = self::clock();
        $handler = self::handler($clients, new TestHandler(), $failures, $clock);
        [$clientId, $secret] = self::registerClient($clients, 'client_secret');
        self::failTimes($handler, $clientId, 10);
        $clock->sleep(300);
        $identifiedAfterTheWindow = $handler(new AuthenticateClientCommand($clientId, $secret, self::IP_ADDRESS));
        self::failTimes($handler, $clientId, 1);
        $clock->sleep(1);

        // WHEN
        $identified = $handler(new AuthenticateClientCommand($clientId, $secret, self::IP_ADDRESS));

        // THEN
        self::assertTrue($identifiedAfterTheWindow->authenticated);
        self::assertSame($clientId, $identified->clientId);
        self::assertTrue($identified->authenticated);
        self::assertSame(1, $failures->failures($clientId, self::IP_ADDRESS));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherCouples(): iterable
    {
        yield 'same client from another address' => ['anotherAddress'];
        yield 'another client from the same address' => ['anotherClient'];
    }

    #[Test]
    #[DataProvider('otherCouples')]
    public function it_should_not_block_another_couple(string $situation): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $handler = self::handler($clients, new TestHandler());
        [$blockedId, $blockedSecret] = self::registerClient($clients, 'client_secret');
        [$otherId, $otherSecret] = self::registerClient($clients, 'client_secret');
        self::failTimes($handler, $blockedId, 10);
        $command = match ($situation) {
            'anotherAddress' => new AuthenticateClientCommand($blockedId, $blockedSecret, '192.0.2.2'),
            default => new AuthenticateClientCommand($otherId, $otherSecret, self::IP_ADDRESS),
        };

        // WHEN
        $identified = $handler($command);

        // THEN
        self::assertSame($command->clientId, $identified->clientId);
        self::assertTrue($identified->authenticated);
    }

    #[Test]
    #[DataProvider('clientIdsThatAreNotWellFormed')]
    public function it_should_never_count_a_client_id_that_is_not_well_formed(string $presentedClientId): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $logs = new TestHandler();
        $failures = new InMemoryAuthenticationFailureCounter();
        $handler = self::handler($clients, $logs, $failures);
        [$confidentialId] = self::registerClient($clients, 'client_secret');
        $clientId = str_replace('CONFIDENTIAL', $confidentialId, $presentedClientId);
        $logs->clear();

        // WHEN
        for ($attempt = 0; $attempt < 11; ++$attempt) {
            self::refusalOf($handler, $clientId, 'x');
        }

        // THEN
        self::assertCount(11, $logs->getRecords());
        foreach ($logs->getRecords() as $record) {
            self::assertSame(Level::Notice, $record->level);
            self::assertSame(['cause' => 'unknown_client', 'client_id' => null, 'ip_address' => self::IP_ADDRESS], $record->context);
        }
        self::assertCount(0, $failures);
    }

    #[Test]
    public function it_should_not_change_the_counter_on_a_success(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $logs = new TestHandler();
        $failures = new InMemoryAuthenticationFailureCounter();
        $clock = self::clock();
        $handler = self::handler($clients, $logs, $failures, $clock);
        [$clientId, $secret] = self::registerClient($clients, 'client_secret');
        self::failTimes($handler, $clientId, 9);
        $clock->sleep(1);
        $identified = $handler(new AuthenticateClientCommand($clientId, $secret, self::IP_ADDRESS));
        $failuresAfterTheSuccess = $failures->failures($clientId, self::IP_ADDRESS);
        $clock->sleep(1);
        self::failTimes($handler, $clientId, 1);
        $clock->sleep(1);
        $logs->clear();

        // WHEN
        $refusal = self::refusalOf($handler, $clientId, $secret);

        // THEN
        self::assertTrue($identified->authenticated);
        self::assertSame(9, $failuresAfterTheSuccess);
        self::assertSame('client_authentication_failed', $refusal->reason);
        self::assertCount(1, $logs->getRecords());
        self::assertSame(Level::Warning, $logs->getRecords()[0]->level);
        self::assertSame('throttled', $logs->getRecords()[0]->context['cause']);
    }

    #[Test]
    public function it_should_create_no_counter_on_a_success(): void
    {
        // GIVEN
        $clients = new InMemoryClientStore();
        $failures = new InMemoryAuthenticationFailureCounter();
        $handler = self::handler($clients, new TestHandler(), $failures);
        [$confidentialId, $secret] = self::registerClient($clients, 'client_secret');
        [$publicId] = self::registerClient($clients, 'none');

        // WHEN
        $handler(new AuthenticateClientCommand($confidentialId, $secret, self::IP_ADDRESS));
        $handler(new AuthenticateClientCommand($publicId, null, self::IP_ADDRESS));

        // THEN
        self::assertCount(0, $failures);
    }

    private static function clock(): MockClock
    {
        return new MockClock(new \DateTimeImmutable('@' . self::T0));
    }

    private static function handler(
        InMemoryClientStore $clients,
        TestHandler $logs,
        ?InMemoryAuthenticationFailureCounter $failures = null,
        ?MockClock $clock = null,
    ): AuthenticateClientHandler {
        return new AuthenticateClientHandler(
            $clients,
            $failures ?? new InMemoryAuthenticationFailureCounter(),
            $clock ?? self::clock(),
            new Logger('app', [$logs]),
        );
    }

    private static function refusalOf(AuthenticateClientHandler $handler, string $clientId, ?string $secret): ClientRefusedException
    {
        return self::captureRefusalOf(
            static fn() => $handler(new AuthenticateClientCommand($clientId, $secret, self::IP_ADDRESS)),
            ClientRefusedException::class,
        );
    }

    private static function failTimes(AuthenticateClientHandler $handler, string $clientId, int $times): void
    {
        for ($attempt = 0; $attempt < $times; ++$attempt) {
            self::refusalOf($handler, $clientId, ClientSecret::generate());
        }
    }

    /**
     * @return array{string, ?string}
     */
    private static function registerClient(InMemoryClientStore $clients, string $method): array
    {
        $registered = (new RegisterClientHandler(
            $clients,
            new MockClock(new \DateTimeImmutable('@' . self::T0)),
            new NullLogger(),
        ))(new RegisterClientCommand($method, 'Billing API'));

        return [$registered->clientId, $registered->secret];
    }

    private static function disable(InMemoryClientStore $clients, string $clientId): void
    {
        (new DisableClientHandler(
            $clients,
            new MockClock(new \DateTimeImmutable('@' . self::T0)),
            new NullLogger(),
        ))(new DisableClientCommand($clientId));
    }

    private static function changeSecret(InMemoryClientStore $clients, string $clientId): void
    {
        (new ChangeClientSecretHandler($clients, new NullLogger()))(new ChangeClientSecretCommand($clientId));
    }
}
