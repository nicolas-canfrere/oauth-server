<?php

declare(strict_types=1);

namespace App\Tests\UserInterface;

use App\Core\Domain\Clients\AuthenticationMethod;
use App\Core\Domain\Clients\Client;
use App\Core\Domain\Jwt\Base64Url;
use App\Infrastructure\Persistence\DbalClientStore;
use Doctrine\DBAL\Connection;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class PresentedSecretsTest extends WebTestCase
{
    private const int T0 = 1797586200;

    private KernelBrowser $client;
    private Application $application;
    private TestHandler $logs;
    private TestHandler $requestLogs;

    /** @var list<string> */
    private array $exceptionMessages = [];

    /** @var list<string> */
    private array $forbidden = [];

    /** @var list<string> */
    private array $responses = [];

    /** @var list<int> */
    private array $statuses = [];

    #[Test]
    public function it_should_never_let_a_presented_secret_out(): void
    {
        // GIVEN
        $this->start();
        ['id' => $confidential, 'secret' => $secret] = $this->confidential();
        ['id' => $disabled] = $this->confidential();
        $this->runCommand('app:clients:disable', ['client_id' => $disabled]);
        $public = $this->publicClient();
        $annexSecret = self::fresh();
        $annex = Base64Url::encode(random_bytes(16));
        (new DbalClientStore(self::getContainer()->get(Connection::class)))->add(new Client(
            $annex,
            'Annex B',
            AuthenticationMethod::ClientSecret,
            hash('sha256', $annexSecret),
            self::T0,
            null,
        ));
        $this->logs->clear();

        // WHEN
        $this->send('grant_type=a&client_id=' . $confidential . '&client_secret=' . $secret);
        $this->send('grant_type=a', ['HTTP_AUTHORIZATION' => self::basic($confidential, $secret)]);
        foreach ([Base64Url::encode(random_bytes(16)), $confidential, $disabled, $public] as $clientId) {
            $this->send('grant_type=a&client_id=' . $clientId . '&client_secret=' . self::fresh());
            $this->send('grant_type=a', ['HTTP_AUTHORIZATION' => self::basic($clientId, self::fresh())]);
        }
        $this->send('client_id=' . $confidential . '&client_secret=' . self::fresh());
        $this->send('grant_type=a&client_id=' . $confidential . '&client_secret=' . self::fresh() . '&client_secret=' . self::fresh());
        $this->send('grant_type=a&client_id=' . $confidential . '&client_secret=' . $secret . '&foo=1&foo=2');
        $this->send('Grant_Type=a&client_id=' . $confidential . '&client_secret=' . self::fresh());
        $this->send('client_id=' . $confidential . '&client_secret=' . self::fresh(), ['CONTENT_TYPE' => 'application/json']);
        $this->send('grant_type=%FF&client_id=' . $confidential . '&client_secret=' . self::fresh());
        $this->send('grant_type=a&client_id=' . $annex . '&client_secret=' . $annexSecret);
        $this->send('grant_type=a', ['HTTP_AUTHORIZATION' => self::basic($annex, $annexSecret)]);
        $this->send('grant_type=a&client_id=' . $confidential . '&client_secret=' . self::fresh(), ['HTTP_AUTHORIZATION' => 'Bearer xyz']);
        $this->send('grant_type=a', ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode(':' . self::fresh())]);
        $this->send('grant_type=a&client_secret=' . self::fresh(), ['HTTP_AUTHORIZATION' => self::basic($confidential, self::fresh())]);
        $this->send('grant_type=a&client_secret=' . self::fresh());
        $this->send('grant_type=a&client_id=' . $confidential, ['HTTP_AUTHORIZATION' => self::basic($confidential, self::fresh())]);
        $this->send('client_id=' . $confidential . '&client_secret=' . self::fresh());
        $blockedSecret = self::fresh();
        for ($attempt = 0; $attempt < 11; ++$attempt) {
            $this->send('grant_type=a&client_id=' . $confidential . '&client_secret=' . $blockedSecret);
        }

        // THEN
        self::assertNotEmpty($this->forbidden);
        self::assertNotEmpty($this->statuses);
        foreach ($this->statuses as $status) {
            self::assertContains($status, [400, 401]);
        }
        $written = [...$this->responses, ...$this->exceptionMessages];
        foreach ([...$this->logs->getRecords(), ...$this->requestLogs->getRecords()] as $record) {
            $written[] = $record->message;
            $written[] = print_r($record->context, true);
        }
        foreach ($written as $text) {
            foreach ($this->forbidden as $value) {
                self::assertStringNotContainsString($value, $text);
            }
        }
    }

    /**
     * @param array<string, ?string> $server
     */
    private function send(string $body, array $server = []): void
    {
        $secrets = [];
        $received = [];
        foreach (explode('&', $body) as $pair) {
            [$name, $value] = explode('=', $pair, 2) + [1 => ''];
            $received[] = urldecode($value);
            if ($name === 'client_secret') {
                $secrets[] = urldecode($value);
            }
        }
        $authorization = $server['HTTP_AUTHORIZATION'] ?? '';
        if (str_starts_with($authorization, 'Basic ')) {
            $encoded = substr($authorization, 6);
            $this->forbidden[] = $encoded;
            $decoded = base64_decode($encoded, true);
            if ($decoded !== false && str_contains($decoded, ':')) {
                [$identifier, $password] = explode(':', $decoded, 2);
                $received[] = $identifier;
                $received[] = $password;
                $secrets[] = $password;
            }
        }
        foreach ($secrets as $secret) {
            $this->forbidden[] = $secret;
            $this->forbidden[] = base64_encode($secret);
        }

        $this->client->request('POST', '/token', server: $server, content: $body);

        $response = $this->client->getResponse();
        $this->statuses[] = $response->getStatusCode();
        $this->responses[] = (string) $response;
        $error = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($error);
        self::assertIsString($error['error']);
        self::assertIsString($error['error_description']);
        foreach ($received as $value) {
            if (\strlen($value) > 3) {
                self::assertStringNotContainsString($value, $error['error']);
                self::assertStringNotContainsString($value, $error['error_description']);
            }
        }
    }

    private function start(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('clock', new MockClock(new \DateTimeImmutable('@' . self::T0)));
        $this->logs = new TestHandler();
        self::getContainer()->get('monolog.logger')->pushHandler($this->logs);
        $this->requestLogs = new TestHandler();
        self::getContainer()->get('monolog.logger.request')->pushHandler($this->requestLogs);
        self::getContainer()->get('event_dispatcher')->addListener(KernelEvents::EXCEPTION, function (ExceptionEvent $event): void {
            for ($exception = $event->getThrowable(); $exception !== null; $exception = $exception->getPrevious()) {
                $this->exceptionMessages[] = $exception->getMessage();
            }
        }, 1000);
        $this->application = new Application($this->client->getKernel());
    }

    /**
     * @return array{id: string, secret: string}
     */
    private function confidential(): array
    {
        $registration = $this->runCommand('app:clients:register', ['method' => 'client_secret', 'name' => 'Billing API']);

        return ['id' => self::valueOf('client_id', $registration), 'secret' => self::valueOf('client_secret', $registration)];
    }

    private function publicClient(): string
    {
        return self::valueOf('client_id', $this->runCommand('app:clients:register', ['method' => 'none', 'name' => 'Mobile app']));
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

    private static function valueOf(string $label, CommandTester $tester): string
    {
        self::assertSame(1, preg_match('/^' . $label . ' (\S+)$/m', $tester->getDisplay(), $matches));

        return $matches[1];
    }

    private static function basic(string $clientId, string $clientSecret): string
    {
        return 'Basic ' . base64_encode($clientId . ':' . $clientSecret);
    }

    private static function fresh(): string
    {
        return Base64Url::encode(random_bytes(32));
    }
}
