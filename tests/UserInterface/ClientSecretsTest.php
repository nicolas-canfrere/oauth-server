<?php

declare(strict_types=1);

namespace App\Tests\UserInterface;

use App\Core\Domain\Jwt\Base64Url;
use Doctrine\DBAL\Connection;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;

final class ClientSecretsTest extends KernelTestCase
{
    private Application $application;

    #[\Override]
    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        self::getContainer()->set('clock', new MockClock(new \DateTimeImmutable('2026-12-18T09:00:00Z')));
        $this->application = new Application($kernel);
    }

    #[Test]
    public function it_should_show_a_secret_once_and_keep_only_its_hash(): void
    {
        // GIVEN
        $logs = new TestHandler();
        self::getContainer()->get('monolog.logger')->pushHandler($logs);

        // WHEN
        $confidentialRegistration = $this->runCommand('app:clients:register', ['method' => 'client_secret', 'name' => 'Billing API']);
        $confidentialId = self::valueOf('client_id', $confidentialRegistration);
        $publicRegistration = $this->runCommand('app:clients:register', ['method' => 'none', 'name' => 'Mobile app']);
        $publicId = self::valueOf('client_id', $publicRegistration);
        $firstList = $this->runCommand('app:clients:list', []);
        $secretChange = $this->runCommand('app:clients:change-secret', ['client_id' => $confidentialId]);
        $disabling = $this->runCommand('app:clients:disable', ['client_id' => $confidentialId]);
        $enabling = $this->runCommand('app:clients:enable', ['client_id' => $confidentialId]);
        $secondList = $this->runCommand('app:clients:list', []);
        $publicSecretChange = $this->runCommand('app:clients:change-secret', ['client_id' => $publicId]);
        $unknownDisabling = $this->runCommand('app:clients:disable', ['client_id' => 'inconnu']);

        // THEN
        $successes = [$confidentialRegistration, $publicRegistration, $firstList, $secretChange, $disabling, $enabling, $secondList];
        $refusals = [$publicSecretChange, $unknownDisabling];
        foreach ($successes as $command) {
            self::assertSame(0, $command->getStatusCode());
        }
        foreach ($refusals as $command) {
            self::assertSame(1, $command->getStatusCode());
        }
        $firstSecret = self::valueOf('client_secret', $confidentialRegistration);
        $secondSecret = self::valueOf('client_secret', $secretChange);
        self::assertSame(1, substr_count($confidentialRegistration->getDisplay(), $firstSecret));
        self::assertSame(1, substr_count($secretChange->getDisplay(), $secondSecret));
        $forbidden = [
            $firstSecret,
            $secondSecret,
            (string) Base64Url::decode($firstSecret),
            (string) Base64Url::decode($secondSecret),
        ];
        $written = [];
        foreach ([...$successes, ...$refusals] as $command) {
            $written[] = $command->getErrorOutput();
            $shown = match ($command) {
                $confidentialRegistration => $firstSecret,
                $secretChange => $secondSecret,
                default => null,
            };
            // The output that creates a secret holds it, and nothing else of any secret.
            $written[] = $shown === null ? $command->getDisplay() : str_replace($shown, '', $command->getDisplay());
        }
        foreach ($logs->getRecords() as $record) {
            $written[] = $record->message;
            $written[] = print_r($record->context, true);
        }
        $rows = self::getContainer()->get(Connection::class)->fetchAllAssociative(
            'SELECT client_id, name, authentication_method, secret_hash, created_at::text AS created_at, disabled_at::text AS disabled_at FROM client',
        );
        foreach ($rows as $row) {
            foreach ($row as $column) {
                $written[] = \is_string($column) ? $column : '';
            }
        }
        foreach ($written as $text) {
            foreach ($forbidden as $value) {
                self::assertStringNotContainsString($value, $text);
            }
        }
        $hashes = array_column($rows, 'secret_hash', 'client_id');
        self::assertSame(hash('sha256', $secondSecret), $hashes[$confidentialId]);
        self::assertNull($hashes[$publicId]);
        // Two registrations, one change of secret, one disabling, one enabling.
        self::assertCount(5, array_filter(
            $logs->getRecords(),
            static fn(LogRecord $record): bool => $record->channel === 'app',
        ));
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
     * The value that a command wrote in its line `<label> <value>`.
     */
    private static function valueOf(string $label, CommandTester $tester): string
    {
        self::assertSame(1, preg_match('/^' . $label . ' (\S+)$/m', $tester->getDisplay(), $matches));

        return $matches[1];
    }
}
