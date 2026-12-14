<?php

declare(strict_types=1);

namespace App\Tests\UserInterface\Http;

use App\Core\Domain\Keys\ServerKey;
use App\Infrastructure\Persistence\DbalKeyStore;
use Doctrine\DBAL\Connection;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class GetJwkSetControllerTest extends WebTestCase
{
    private const string ANNOUNCEMENT_DELAY = 'KEY_ANNOUNCEMENT_DELAY';

    private const string CLAIMS = '{"iss":"https://as.example","exp":4102444800}';

    private KernelBrowser $client;

    private Application $application;

    /** @var array<string, array{mixed, mixed}> the value of each changed setting in `$_ENV` and in `$_SERVER` */
    private array $originalSettings = [];

    /** @var list<string> */
    private array $files = [];

    #[\Override]
    protected function tearDown(): void
    {
        foreach ($this->originalSettings as $name => [$env, $server]) {
            self::restore($_ENV, $name, $env);
            self::restore($_SERVER, $name, $server);
        }
        foreach ($this->files as $file) {
            unlink($file);
        }

        parent::tearDown();
    }

    #[Test]
    public function it_should_serve_the_published_jwk_set_as_a_jwk_set_document(): void
    {
        // GIVEN
        $this->start([]);
        $this->activeKey('RS256');
        $this->runCommand('app:keys:generate', ['algorithm' => 'ES256']);
        $token = rtrim($this->sign('RS256')->getDisplay(), "\n");

        // WHEN
        $this->client->request('GET', '/.well-known/jwks.json');

        // THEN
        self::assertResponseStatusCodeSame(200);
        $response = $this->client->getResponse();
        self::assertSame('application/jwk-set+json', $response->headers->get('Content-Type'));
        $body = (string) $response->getContent();
        self::assertTrue(mb_check_encoding($body, 'UTF-8'));
        self::assertSame($this->publishedJwkSet(), $body);
        self::assertSame(0, $this->verify($body, $token)->getStatusCode());
    }

    #[Test]
    public function it_should_serve_an_empty_jwk_set_without_keys(): void
    {
        // GIVEN
        $this->start([]);

        // WHEN
        $this->client->request('GET', '/.well-known/jwks.json');

        // THEN
        self::assertResponseStatusCodeSame(200);
        self::assertSame('{"keys":[]}', $this->client->getResponse()->getContent());
    }

    #[Test]
    public function it_should_let_caches_keep_the_jwk_set_for_at_most_one_hour(): void
    {
        // GIVEN
        $this->start([self::ANNOUNCEMENT_DELAY => '86400']);

        // WHEN
        $this->client->request('GET', '/.well-known/jwks.json');

        // THEN
        self::assertResponseStatusCodeSame(200);
        $directives = array_map(
            trim(...),
            explode(',', (string) $this->client->getResponse()->headers->get('Cache-Control')),
        );
        self::assertContains('public', $directives);
        self::assertContains('max-age=3600', $directives);
    }

    #[Test]
    public function it_should_answer_500_with_a_negative_announcement_delay(): void
    {
        // GIVEN
        $this->start([self::ANNOUNCEMENT_DELAY => '-1']);

        // WHEN
        $this->client->request('GET', '/.well-known/jwks.json');

        // THEN
        self::assertResponseStatusCodeSame(500);
    }

    #[Test]
    public function it_should_log_nothing_when_serving_the_jwk_set(): void
    {
        // GIVEN
        $this->start([]);
        $logs = new TestHandler();
        self::getContainer()->get('monolog.logger')->pushHandler($logs);
        $this->activeKey('RS256');
        $logs->clear();

        // WHEN
        $this->client->request('GET', '/.well-known/jwks.json');

        // THEN
        self::assertResponseStatusCodeSame(200);
        self::assertSame([], array_filter(
            $logs->getRecords(),
            static fn(LogRecord $record): bool => $record->channel === 'app',
        ));
    }

    #[Test]
    public function it_should_verify_with_the_served_jwk_set_a_jwt_signed_with_the_server_key(): void
    {
        // GIVEN
        $this->start([]);
        $kid = $this->activeKey('ES256');
        $signature = $this->sign('ES256');
        $token = rtrim($signature->getDisplay(), "\n");
        $this->client->request('GET', '/.well-known/jwks.json');

        // WHEN
        $verification = $this->verify((string) $this->client->getResponse()->getContent(), $token);

        // THEN
        self::assertSame(0, $signature->getStatusCode());
        self::assertMatchesRegularExpression('/\A[\w-]+\.[\w-]+\.[\w-]+\n\z/', $signature->getDisplay());
        self::assertSame(0, $verification->getStatusCode());
        self::assertSame(
            '{"alg":"ES256","typ":"JWT","kid":"' . $kid . '"}' . "\n" . self::CLAIMS . "\n",
            $verification->getDisplay(),
        );
        self::assertSame('', $verification->getErrorOutput());
    }

    /**
     * Writes the settings, then creates the client, whose kernel is kept between two requests.
     *
     * @param array<string, string> $settings
     */
    private function start(array $settings): void
    {
        foreach ($settings as $name => $value) {
            $this->originalSettings[$name] ??= [$_ENV[$name] ?? null, $_SERVER[$name] ?? null];
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }

        $this->client = self::createClient();
        $this->client->disableReboot();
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

    /**
     * Creates a server key of the algorithm, and activates it before its announcement delay.
     *
     * @return string the kid of the key
     */
    private function activeKey(string $algorithm): string
    {
        $kid = explode(' ', $this->runCommand('app:keys:generate', ['algorithm' => $algorithm])->getDisplay())[0];
        $this->runCommand('app:keys:activate', ['--force' => true, 'kid' => $kid]);

        return $kid;
    }

    private function sign(string $algorithm): CommandTester
    {
        return $this->runCommand('app:jwt:sign', ['--server-key' => true, '--alg' => $algorithm, '--typ' => 'JWT', 'claims' => self::CLAIMS]);
    }

    private function verify(string $jwkSet, string $token): CommandTester
    {
        $jwkSetFile = (string) tempnam(sys_get_temp_dir(), 'jwks');
        file_put_contents($jwkSetFile, $jwkSet);
        $this->files[] = $jwkSetFile;

        return $this->runCommand(
            'app:jwt:verify',
            ['--jwks' => $jwkSetFile, '--typ' => 'JWT', '--iss' => 'https://as.example', '--no-aud' => true, 'token' => $token],
        );
    }

    /**
     * The public form of every key of the database, in the order of the key store.
     */
    private function publishedJwkSet(): string
    {
        $keys = new DbalKeyStore(self::getContainer()->get(Connection::class));

        return '{"keys":[' . implode(',', array_map(static fn(ServerKey $key): string => $key->publicJwk, $keys->all())) . ']}';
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
