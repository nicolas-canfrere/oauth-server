<?php

declare(strict_types=1);

namespace App\Tests\UserInterface\Cli;

use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;

final class ClientConsoleCommandsTest extends KernelTestCase
{
    // Stand, in the input of a data provider, for the client_id of a client that the test creates.
    private const string ACTIVE_CLIENT = '<active>';
    private const string DISABLED_CLIENT = '<disabled>';
    private const string PUBLIC_CLIENT = '<public>';

    private Application $application;

    private MockClock $clock;

    #[\Override]
    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $this->clock = new MockClock(new \DateTimeImmutable('2026-12-18T09:00:00Z'));
        self::getContainer()->set('clock', $this->clock);
        $this->application = new Application($kernel);
    }

    #[Test]
    public function it_should_write_the_lines_of_each_command_during_the_life_of_a_client(): void
    {
        // WHEN
        $confidentialRegistration = $this->runCommand('app:clients:register', ['method' => 'client_secret', 'name' => 'Billing API']);
        $confidentialId = self::clientIdOf($confidentialRegistration);
        $this->clock->sleep(10);
        $publicRegistration = $this->runCommand('app:clients:register', ['method' => 'none', 'name' => 'Mobile app']);
        $publicId = self::clientIdOf($publicRegistration);
        $disabling = $this->runCommand('app:clients:disable', ['client_id' => $publicId]);
        $list = $this->runCommand('app:clients:list', []);
        $enabling = $this->runCommand('app:clients:enable', ['client_id' => $publicId]);
        $secretChange = $this->runCommand('app:clients:change-secret', ['client_id' => $confidentialId]);

        // THEN
        $secretLines = '/\Aclient_id ([A-Za-z0-9_-]{22})\nclient_secret ([A-Za-z0-9_-]{43})\n\z/';
        self::assertSame(1, preg_match($secretLines, $confidentialRegistration->getDisplay(), $registered));
        self::assertSame(1, preg_match($secretLines, $secretChange->getDisplay(), $changed));
        self::assertSame($confidentialId, $changed[1]);
        self::assertNotSame($registered[2], $changed[2]);
        self::assertMatchesRegularExpression('/\A[A-Za-z0-9_-]{22}\z/', $publicId);
        self::assertSucceededWith($registered[0], $confidentialRegistration);
        self::assertSucceededWith('client_id ' . $publicId . "\n", $publicRegistration);
        self::assertSucceededWith($publicId . " disabled\n", $disabling);
        self::assertSucceededWith(
            $confidentialId . " client_secret active 2026-12-18T09:00:00Z Billing API\n"
            . $publicId . " none disabled 2026-12-18T09:00:10Z Mobile app\n",
            $list,
        );
        self::assertSucceededWith($publicId . " active\n", $enabling);
        self::assertSucceededWith($changed[0], $secretChange);
    }

    #[Test]
    public function it_should_list_nothing_without_clients(): void
    {
        // WHEN
        $list = $this->runCommand('app:clients:list', []);

        // THEN
        self::assertSucceededWith('', $list);
    }

    /**
     * @return iterable<string, array{string, array<string, string>, string}>
     */
    public static function refusals(): iterable
    {
        yield 'register without arguments' => ['app:clients:register', [], 'invalid_usage'];
        yield 'register without a name' => ['app:clients:register', ['method' => 'client_secret'], 'invalid_usage'];
        yield 'register an empty name' => ['app:clients:register', ['method' => 'client_secret', 'name' => ''], 'invalid_usage'];
        yield 'register an empty method' => ['app:clients:register', ['method' => '', 'name' => 'Billing API'], 'invalid_usage'];
        yield 'register a public client with an empty name' => ['app:clients:register', ['method' => 'none', 'name' => ''], 'invalid_usage'];
        yield 'register an unsupported method' => ['app:clients:register', ['method' => 'client_secret_basic', 'name' => 'Billing API'], 'unsupported_authentication_method'];
        yield 'register a name with a line feed' => ['app:clients:register', ['method' => 'none', 'name' => "a\nb"], 'invalid_client_name'];
        yield 'change the secret without a client_id' => ['app:clients:change-secret', [], 'invalid_usage'];
        yield 'change the secret of an unknown client' => ['app:clients:change-secret', ['client_id' => 'inconnu'], 'client_not_found'];
        yield 'change the secret of an invalid UTF-8 client_id' => ['app:clients:change-secret', ['client_id' => "\xFF"], 'client_not_found'];
        yield 'change the secret of a public client' => ['app:clients:change-secret', ['client_id' => self::PUBLIC_CLIENT], 'client_not_confidential'];
        yield 'disable without a client_id' => ['app:clients:disable', [], 'invalid_usage'];
        yield 'disable an unknown client' => ['app:clients:disable', ['client_id' => 'inconnu'], 'client_not_found'];
        yield 'disable a very long client_id' => ['app:clients:disable', ['client_id' => str_repeat('a', 10_000)], 'client_not_found'];
        yield 'disable a disabled client' => ['app:clients:disable', ['client_id' => self::DISABLED_CLIENT], 'client_already_disabled'];
        yield 'enable without a client_id' => ['app:clients:enable', [], 'invalid_usage'];
        yield 'enable an unknown client' => ['app:clients:enable', ['client_id' => 'inconnu'], 'client_not_found'];
        yield 'enable an active client' => ['app:clients:enable', ['client_id' => self::ACTIVE_CLIENT], 'client_already_active'];
    }

    /**
     * @param array<string, string> $input
     */
    #[Test]
    #[DataProvider('refusals')]
    public function it_should_write_the_reason_of_a_refusal_on_the_error_output(string $command, array $input, string $reason): void
    {
        // GIVEN
        $clientIds = [
            self::ACTIVE_CLIENT => $this->register('client_secret'),
            self::DISABLED_CLIENT => $this->register('client_secret'),
            self::PUBLIC_CLIENT => $this->register('none'),
        ];
        $this->runCommand('app:clients:disable', ['client_id' => $clientIds[self::DISABLED_CLIENT]]);
        $input = array_map(static fn(string $value): string => $clientIds[$value] ?? $value, $input);

        // WHEN
        $tester = $this->runCommand($command, $input);

        // THEN
        self::assertSame(1, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertMatchesRegularExpression('/\A' . $reason . ': \S[^\n]*\n\z/', $tester->getErrorOutput());
    }

    #[Test]
    public function it_should_log_nothing_when_listing_the_clients(): void
    {
        // GIVEN
        $logs = new TestHandler();
        self::getContainer()->get('monolog.logger')->pushHandler($logs);
        $this->register('client_secret');
        $logs->clear();

        // WHEN
        $this->runCommand('app:clients:list', []);

        // THEN
        self::assertSame([], array_filter(
            $logs->getRecords(),
            static fn(LogRecord $record): bool => $record->channel === 'app',
        ));
    }

    private function register(string $method): string
    {
        return self::clientIdOf($this->runCommand('app:clients:register', ['method' => $method, 'name' => 'Billing API']));
    }

    /**
     * @param array<string, string> $input
     */
    private function runCommand(string $command, array $input): CommandTester
    {
        $tester = new CommandTester($this->application->find($command));
        $tester->execute($input, ['capture_stderr_separately' => true]);

        return $tester;
    }

    /**
     * The client_id that `app:clients:register` wrote, in the line `client_id <client_id>`.
     */
    private static function clientIdOf(CommandTester $registration): string
    {
        self::assertSame(1, preg_match('/\Aclient_id (\S+)\n/', $registration->getDisplay(), $matches));

        return $matches[1];
    }

    private static function assertSucceededWith(string $expectedOutput, CommandTester $tester): void
    {
        self::assertSame(0, $tester->getStatusCode());
        self::assertSame($expectedOutput, $tester->getDisplay());
        self::assertSame('', $tester->getErrorOutput());
    }
}
