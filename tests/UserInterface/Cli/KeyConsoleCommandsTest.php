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

final class KeyConsoleCommandsTest extends KernelTestCase
{
    // Stands, in the input of a data provider, for the kid of the key that the test creates.
    private const string KID = '<kid>';

    private const string ANNOUNCEMENT_DELAY = 'KEY_ANNOUNCEMENT_DELAY';

    private const string RETENTION_DELAY = 'KEY_RETENTION_DELAY';

    private Application $application;

    private MockClock $clock;

    /** @var array<string, array{mixed, mixed}> the value of each changed setting in `$_ENV` and in `$_SERVER` */
    private array $originalSettings = [];

    #[\Override]
    protected function tearDown(): void
    {
        foreach ($this->originalSettings as $name => [$env, $server]) {
            self::restore($_ENV, $name, $env);
            self::restore($_SERVER, $name, $server);
        }

        parent::tearDown();
    }

    #[Test]
    public function it_should_write_one_line_per_changed_key_during_a_rotation(): void
    {
        // GIVEN
        $this->boot([self::ANNOUNCEMENT_DELAY => '0', self::RETENTION_DELAY => '0']);

        // WHEN
        $firstGeneration = $this->runCommand('app:keys:generate', ['algorithm' => 'RS256']);
        $kid1 = self::kidOf($firstGeneration);
        $this->clock->modify('+1 hour');
        $firstActivation = $this->runCommand('app:keys:activate', ['kid' => $kid1]);
        $kid2 = self::kidOf($this->runCommand('app:keys:generate', ['algorithm' => 'RS256']));
        $this->clock->modify('+1 hour');
        $secondActivation = $this->runCommand('app:keys:activate', ['kid' => $kid2]);
        $firstPrune = $this->runCommand('app:keys:prune', []);
        $secondPrune = $this->runCommand('app:keys:prune', []);
        $removal = $this->runCommand('app:keys:remove', ['kid' => $kid2]);

        // THEN
        self::assertSucceededWith($kid1 . " announced\n", $firstGeneration);
        self::assertSucceededWith($kid1 . " active\n", $firstActivation);
        self::assertSucceededWith($kid2 . " active\n" . $kid1 . " retired\n", $secondActivation);
        self::assertSucceededWith($kid1 . " removed\n", $firstPrune);
        self::assertSucceededWith('', $secondPrune);
        self::assertSucceededWith($kid2 . " removed\n", $removal);
    }

    #[Test]
    public function it_should_activate_a_key_before_the_delay_with_the_force_option(): void
    {
        // GIVEN
        $this->boot([self::ANNOUNCEMENT_DELAY => '86400']);
        $kid = self::kidOf($this->runCommand('app:keys:generate', ['algorithm' => 'ES256']));

        // WHEN
        $activation = $this->runCommand('app:keys:activate', ['--force' => true, 'kid' => $kid]);

        // THEN
        self::assertSucceededWith($kid . " active\n", $activation);
    }

    /**
     * @return iterable<string, array{string, array<string, string|bool>, string, array<string, string>}>
     */
    public static function refusals(): iterable
    {
        yield 'generate HS256' => ['app:keys:generate', ['algorithm' => 'HS256'], 'unsupported_algorithm', []];
        yield 'generate without an algorithm' => ['app:keys:generate', [], 'invalid_usage', []];
        yield 'generate an empty algorithm' => ['app:keys:generate', ['algorithm' => ''], 'invalid_usage', []];
        yield 'activate before the delay' => ['app:keys:activate', ['kid' => self::KID], 'announcement_delay_not_elapsed', []];
        yield 'activate an unknown kid' => ['app:keys:activate', ['kid' => 'unknown'], 'key_not_found', []];
        yield 'activate without a kid' => ['app:keys:activate', [], 'invalid_usage', []];
        yield 'activate with the force option and without a kid' => ['app:keys:activate', ['--force' => true], 'invalid_usage', []];
        yield 'activate an empty kid' => ['app:keys:activate', ['kid' => ''], 'invalid_usage', []];
        yield 'remove an unknown kid' => ['app:keys:remove', ['kid' => 'unknown'], 'key_not_found', []];
        yield 'remove without a kid' => ['app:keys:remove', [], 'invalid_usage', []];
        yield 'remove an empty kid' => ['app:keys:remove', ['kid' => ''], 'invalid_usage', []];
        yield 'prune with a negative retention delay' => ['app:keys:prune', [], 'invalid_configuration', [self::RETENTION_DELAY => '-1']];
        yield 'list with a negative announcement delay' => ['app:keys:list', [], 'invalid_configuration', [self::ANNOUNCEMENT_DELAY => '-1']];
    }

    /**
     * @param array<string, string|bool> $input
     * @param array<string, string>      $settings
     */
    #[Test]
    #[DataProvider('refusals')]
    public function it_should_write_the_reason_of_a_refusal_on_the_error_output(string $command, array $input, string $reason, array $settings): void
    {
        // GIVEN
        $this->boot([self::ANNOUNCEMENT_DELAY => '86400', ...$settings]);
        $kid = self::kidOf($this->runCommand('app:keys:generate', ['algorithm' => 'RS256']));
        $input = array_map(static fn(string|bool $value): string|bool => $value === self::KID ? $kid : $value, $input);

        // WHEN
        $tester = $this->runCommand($command, $input);

        // THEN
        self::assertSame(1, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertMatchesRegularExpression('/\A' . $reason . ': \S[^\n]*\n\z/', $tester->getErrorOutput());
    }

    /**
     * @return iterable<string, array{string, array<string, string>, array<string, string>}>
     */
    public static function refusalsOfEachCommand(): iterable
    {
        yield 'generate' => ['app:keys:generate', [], []];
        yield 'activate' => ['app:keys:activate', [], []];
        yield 'prune' => ['app:keys:prune', [], [self::RETENTION_DELAY => '-1']];
        yield 'remove' => ['app:keys:remove', [], []];
        yield 'list' => ['app:keys:list', [], [self::ANNOUNCEMENT_DELAY => '-1']];
    }

    /**
     * @param array<string, string> $input
     * @param array<string, string> $settings
     */
    #[Test]
    #[DataProvider('refusalsOfEachCommand')]
    public function it_should_write_the_reason_on_the_output_when_there_is_no_error_output(string $command, array $input, array $settings): void
    {
        // GIVEN
        $this->boot($settings);
        $tester = new CommandTester($this->application->find($command));

        // WHEN
        $tester->execute($input);

        // THEN
        self::assertSame(1, $tester->getStatusCode());
        self::assertMatchesRegularExpression('/\A[a-z_]+: \S[^\n]*\n\z/', $tester->getDisplay());
    }

    #[Test]
    public function it_should_list_each_key_with_its_state_and_its_next_instant_in_utc(): void
    {
        // GIVEN
        $this->boot([self::ANNOUNCEMENT_DELAY => '3600', self::RETENTION_DELAY => '7200'], '2026-12-14T09:00:00Z');
        $kid1 = self::kidOf($this->runCommand('app:keys:generate', ['algorithm' => 'RS256']));
        $this->clock->modify('+1 hour');
        $this->runCommand('app:keys:activate', ['kid' => $kid1]);
        $this->clock->modify('+1 hour');
        $kid2 = self::kidOf($this->runCommand('app:keys:generate', ['algorithm' => 'RS256']));
        $this->clock->modify('+1 hour');
        $this->runCommand('app:keys:activate', ['kid' => $kid2]);
        $this->clock->modify('+30 minutes');
        $kid3 = self::kidOf($this->runCommand('app:keys:generate', ['algorithm' => 'ES256']));

        // WHEN
        $list = $this->runCommand('app:keys:list', []);

        // THEN
        self::assertSucceededWith(
            $kid1 . " RS256 retired 2026-12-14T14:00:00Z\n"
            . $kid2 . " RS256 active -\n"
            . $kid3 . " ES256 announced 2026-12-14T13:30:00Z\n",
            $list,
        );
    }

    #[Test]
    public function it_should_list_nothing_without_keys(): void
    {
        // GIVEN
        $this->boot([]);

        // WHEN
        $list = $this->runCommand('app:keys:list', []);

        // THEN
        self::assertSucceededWith('', $list);
    }

    #[Test]
    public function it_should_log_nothing_when_listing_the_keys(): void
    {
        // GIVEN
        $this->boot([]);
        $logs = new TestHandler();
        self::getContainer()->get('monolog.logger')->pushHandler($logs);
        $this->runCommand('app:keys:generate', ['algorithm' => 'RS256']);
        $logs->clear();

        // WHEN
        $this->runCommand('app:keys:list', []);

        // THEN
        self::assertSame([], array_filter(
            $logs->getRecords(),
            static fn(LogRecord $record): bool => $record->channel === 'app',
        ));
    }

    /**
     * Writes the settings, then boots the kernel with the current instant of the clock set to `$now`.
     *
     * @param array<string, string> $settings
     */
    private function boot(array $settings, string $now = '2026-12-14T09:00:00Z'): void
    {
        foreach ($settings as $name => $value) {
            $this->originalSettings[$name] ??= [$_ENV[$name] ?? null, $_SERVER[$name] ?? null];
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }

        $kernel = self::bootKernel();
        $this->clock = new MockClock(new \DateTimeImmutable($now));
        self::getContainer()->set('clock', $this->clock);
        $this->application = new Application($kernel);
    }

    /**
     * @param array<string, string|bool> $input
     */
    private function runCommand(string $command, array $input): CommandTester
    {
        $tester = new CommandTester($this->application->find($command));
        $tester->execute($input, ['capture_stderr_separately' => true]);

        return $tester;
    }

    /**
     * The kid that `app:keys:generate` wrote, in the line `<kid> announced`.
     */
    private static function kidOf(CommandTester $generation): string
    {
        return explode(' ', $generation->getDisplay())[0];
    }

    private static function assertSucceededWith(string $expectedOutput, CommandTester $tester): void
    {
        self::assertSame(0, $tester->getStatusCode());
        self::assertSame($expectedOutput, $tester->getDisplay());
        self::assertSame('', $tester->getErrorOutput());
    }

    /**
     * @param array<mixed> $variables
     */
    private static function restore(array &$variables, string $name, mixed $value): void
    {
        if ($value === null) {
            unset($variables[$name]);

            return;
        }

        $variables[$name] = $value;
    }
}
