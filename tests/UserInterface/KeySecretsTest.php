<?php

declare(strict_types=1);

namespace App\Tests\UserInterface;

use App\Core\Domain\Jwt\Base64Url;
use App\Infrastructure\Persistence\DbalKeyStore;
use Doctrine\DBAL\Connection;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;

final class KeySecretsTest extends WebTestCase
{
    private const string ENCRYPTION_SECRET = 'KEY_ENCRYPTION_SECRET';

    private const string ANNOUNCEMENT_DELAY = 'KEY_ANNOUNCEMENT_DELAY';

    private const string RETENTION_DELAY = 'KEY_RETENTION_DELAY';

    // Test values, not secrets: the base64 of 32 bytes each.
    private const string SECRET = 'KH4McUj15Nm0TnalnxUvXgXqBSCZ2Ji681nOLPDXE3k=';
    private const string OTHER_SECRET = 'WuA73c8dp1RklKfG6lhyObIiGd1v9deKDvfJvbSmkoQ=';

    private const array PRIVATE_MEMBERS = ['d', 'p', 'q', 'dp', 'dq', 'qi'];

    private const int NONCE_LENGTH = 24;

    private const string CLAIMS = '{"iss":"https://as.example","exp":4102444800}';

    private const string NOW = '2026-12-14T09:00:00Z';

    private KernelBrowser $client;

    private Application $application;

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
    public function it_should_write_no_private_member_and_no_secret_during_a_rotation(): void
    {
        // GIVEN
        $this->start([self::ENCRYPTION_SECRET => self::SECRET, self::ANNOUNCEMENT_DELAY => '0', self::RETENTION_DELAY => '0']);
        $logs = new TestHandler();
        self::getContainer()->get('monolog.logger')->pushHandler($logs);
        $commands = [];
        $responses = [];
        $privateValues = [];

        // WHEN
        foreach (['RS256', 'ES256'] as $algorithm) {
            $kids = [];
            for ($generation = 0; $generation < 2; ++$generation) {
                $commands[] = $generated = $this->runCommand('app:keys:generate', ['algorithm' => $algorithm]);
                $kid = self::kidOf($generated);
                $privateValues = [...$privateValues, ...$this->privateValues($kid)];
                $commands[] = $this->runCommand('app:keys:activate', ['kid' => $kid]);
                $kids[] = $kid;
            }
            $commands[] = $this->runCommand('app:keys:list', []);
            $commands[] = $this->runCommand('app:jwt:sign', ['--server-key' => true, '--alg' => $algorithm, '--typ' => 'JWT', 'claims' => self::CLAIMS]);
            $this->client->request('GET', '/.well-known/jwks.json');
            $responses[] = $this->client->getResponse();
            $commands[] = $this->runCommand('app:keys:prune', []);
            $commands[] = $this->runCommand('app:keys:remove', ['kid' => $kids[1]]);
        }
        $unknownActivation = $this->runCommand('app:keys:activate', ['kid' => 'unknown']);

        // THEN
        foreach ($commands as $command) {
            self::assertSame(0, $command->getStatusCode());
        }
        self::assertSame(1, $unknownActivation->getStatusCode());
        $commands[] = $unknownActivation;
        // Six private members for each of the two RSA keys, one for each of the two EC keys.
        self::assertCount(2 * 6 + 2 * 1, $privateValues);
        $written = [];
        foreach ($responses as $response) {
            self::assertSame(200, $response->getStatusCode());
            $written[] = (string) $response->getContent();
        }
        foreach ($commands as $command) {
            $written[] = $command->getDisplay();
            $written[] = $command->getErrorOutput();
        }
        foreach ($logs->getRecords() as $record) {
            $written[] = $record->message;
            $written[] = print_r($record->context, true);
        }
        $forbidden = [self::SECRET, self::secretBytes(self::SECRET), ...array_merge(...$privateValues)];
        foreach ($written as $text) {
            foreach ($forbidden as $value) {
                self::assertStringNotContainsString($value, $text);
            }
        }
    }

    #[Test]
    public function it_should_show_nothing_of_a_sealed_key_that_does_not_open(): void
    {
        // GIVEN
        $this->start([self::ENCRYPTION_SECRET => self::SECRET]);
        $kid = self::kidOf($this->runCommand('app:keys:generate', ['algorithm' => 'RS256']));
        $this->runCommand('app:keys:activate', ['--force' => true, 'kid' => $kid]);
        $sealed = (string) $this->keys()->find($kid)?->sealedPrivateJwk;
        self::ensureKernelShutdown();
        $this->start([self::ENCRYPTION_SECRET => self::OTHER_SECRET]);

        // WHEN
        $signature = $this->runCommand('app:jwt:sign', ['--server-key' => true, '--alg' => 'RS256', '--typ' => 'JWT', 'claims' => self::CLAIMS]);

        // THEN
        self::assertSame(1, $signature->getStatusCode());
        self::assertSame('', $signature->getDisplay());
        $errorOutput = $signature->getErrorOutput();
        self::assertStringStartsWith('unreadable_key:', $errorOutput);
        $forbidden = [
            self::OTHER_SECRET,
            self::secretBytes(self::OTHER_SECRET),
            self::SECRET,
            self::secretBytes(self::SECRET),
            $sealed,
            base64_encode($sealed),
            Base64Url::encode($sealed),
            bin2hex($sealed),
            substr($sealed, 0, self::NONCE_LENGTH),
            substr($sealed, self::NONCE_LENGTH),
        ];
        foreach ($forbidden as $value) {
            self::assertStringNotContainsString($value, $errorOutput);
        }
    }

    #[Test]
    public function it_should_run_what_needs_no_encryption_secret_with_an_invalid_one(): void
    {
        // GIVEN
        $this->start([self::ENCRYPTION_SECRET => self::SECRET, self::ANNOUNCEMENT_DELAY => '0', self::RETENTION_DELAY => '86400']);
        $retiredKid = self::kidOf($this->runCommand('app:keys:generate', ['algorithm' => 'RS256']));
        $this->runCommand('app:keys:activate', ['kid' => $retiredKid]);
        $activeKid = self::kidOf($this->runCommand('app:keys:generate', ['algorithm' => 'RS256']));
        $this->runCommand('app:keys:activate', ['kid' => $activeKid]);
        self::ensureKernelShutdown();
        $this->start([self::ENCRYPTION_SECRET => '!'], '+86401 seconds');

        // WHEN
        $list = $this->runCommand('app:keys:list', []);
        $this->client->request('GET', '/.well-known/jwks.json');
        $prune = $this->runCommand('app:keys:prune', []);
        $removal = $this->runCommand('app:keys:remove', ['kid' => $activeKid]);

        // THEN
        // Both keys are created at the same instant: the list orders them by kid.
        $lines = [$retiredKid . " RS256 retired 2026-12-15T09:00:00Z\n", $activeKid . " RS256 active -\n"];
        sort($lines, \SORT_STRING);
        self::assertSucceededWith(implode('', $lines), $list);
        self::assertResponseStatusCodeSame(200);
        self::assertSucceededWith($retiredKid . " removed\n", $prune);
        self::assertSucceededWith($activeKid . " removed\n", $removal);
    }

    /**
     * Writes the settings, then creates the client, whose kernel is kept between two requests, with the current
     * instant of the clock set to the instant of the test moved by `$move`.
     *
     * @param array<string, string> $settings
     */
    private function start(array $settings, string $move = '+0 seconds'): void
    {
        foreach ($settings as $name => $value) {
            $this->originalSettings[$name] ??= [$_ENV[$name] ?? null, $_SERVER[$name] ?? null];
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }

        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('clock', new MockClock((new \DateTimeImmutable(self::NOW))->modify($move)));
        $this->application = new Application($this->client->getKernel());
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

    private function keys(): DbalKeyStore
    {
        return new DbalKeyStore(self::getContainer()->get(Connection::class));
    }

    /**
     * Each private member of the stored key, read by opening its sealed key with the encryption secret of the test.
     *
     * @return list<array{string, string}> each value in base64url and in decoded bytes
     */
    private function privateValues(string $kid): array
    {
        $sealed = (string) $this->keys()->find($kid)?->sealedPrivateJwk;
        $privateJwk = sodium_crypto_secretbox_open(
            substr($sealed, self::NONCE_LENGTH),
            substr($sealed, 0, self::NONCE_LENGTH),
            self::secretBytes(self::SECRET),
        );
        self::assertIsString($privateJwk);
        $members = json_decode($privateJwk, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($members);

        $values = [];
        foreach (array_intersect_key($members, array_flip(self::PRIVATE_MEMBERS)) as $value) {
            self::assertIsString($value);
            $values[] = [$value, (string) Base64Url::decode($value)];
        }

        return $values;
    }

    private static function secretBytes(string $base64Secret): string
    {
        return sodium_base642bin($base64Secret, SODIUM_BASE64_VARIANT_ORIGINAL);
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
