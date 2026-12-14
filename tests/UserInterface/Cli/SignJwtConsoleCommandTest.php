<?php

declare(strict_types=1);

namespace App\Tests\UserInterface\Cli;

use App\Tests\Support\Jwt\RfcVectors;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class SignJwtConsoleCommandTest extends KernelTestCase
{
    // Stands, in the input of a data provider, for the path of the key file that the test writes.
    private const string KEY_FILE = '<key file>';

    // Stands, in the input of a data provider, for the path of a key file that does not exist.
    private const string ABSENT_KEY_FILE = '<absent key file>';

    private const array SECRET_MEMBERS = ['k', 'd', 'p', 'q', 'dp', 'dq', 'qi'];

    /** @var list<string> */
    private array $keyFiles = [];

    #[\Override]
    protected function tearDown(): void
    {
        foreach ($this->keyFiles as $keyFile) {
            unlink($keyFile);
        }

        parent::tearDown();
    }

    #[Test]
    public function it_should_write_the_jwt_and_a_line_feed_on_the_standard_output(): void
    {
        // GIVEN
        $tester = self::tester();
        $keyFile = $this->keyFile(RfcVectors::jwkJson('rfc7515-a1'));

        // WHEN
        $tester->execute(
            ['--key' => $keyFile, '--alg' => 'HS256', '--typ' => 'JWT', 'claims' => '{"iss":"joe","exp":1300819380}'],
            ['capture_stderr_separately' => true],
        );

        // THEN
        self::assertSame(0, $tester->getStatusCode());
        self::assertSame(
            "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpc3MiOiJqb2UiLCJleHAiOjEzMDA4MTkzODB9.vtajAuiiED5N1IlkJw6biq1sZzHqaV69C97gFipZlqk\n",
            $tester->getDisplay(),
        );
    }

    #[Test]
    public function it_should_sign_with_the_active_key_of_the_server(): void
    {
        // GIVEN
        $application = new Application(self::bootKernel());
        $kid = self::activeKey($application, 'ES256');
        $tester = new CommandTester($application->find('app:jwt:sign'));

        // WHEN
        $tester->execute(
            ['--server-key' => true, '--alg' => 'ES256', '--typ' => 'JWT', 'claims' => '{"iss":"https://as.example","exp":4102444800}'],
            ['capture_stderr_separately' => true],
        );

        // THEN
        self::assertSame(0, $tester->getStatusCode());
        self::assertMatchesRegularExpression('/\A[\w-]+\.[\w-]+\.[\w-]+\n\z/', $tester->getDisplay());
        self::assertSame(
            '{"alg":"ES256","typ":"JWT","kid":"' . $kid . '"}',
            base64_decode(strtr(explode('.', $tester->getDisplay())[0], '-_', '+/'), true),
        );
        self::assertSame('', $tester->getErrorOutput());
    }

    #[Test]
    public function it_should_write_the_reason_when_no_key_is_active(): void
    {
        // GIVEN
        $tester = self::tester();

        // WHEN
        $tester->execute(
            ['--server-key' => true, '--alg' => 'RS256', '--typ' => 'JWT', 'claims' => '{}'],
            ['capture_stderr_separately' => true],
        );

        // THEN
        self::assertSame(1, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertStringStartsWith('no_active_key:', $tester->getErrorOutput());
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function refusals(): iterable
    {
        yield 'no algorithm' => [['--key' => self::KEY_FILE, '--typ' => 'JWT', 'claims' => '{}'], 'algorithm_required'];
        yield 'type with a slash' => [
            ['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => 'application/jwt', 'claims' => '{}'],
            'invalid_type',
        ];
        yield 'claims that are an array' => [
            ['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => 'JWT', 'claims' => '[]'],
            'invalid_claims',
        ];
        yield 'empty type' => [
            ['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => '', 'claims' => '{}'],
            'invalid_type',
        ];
    }

    /**
     * @param array<string, string> $input
     */
    #[Test]
    #[DataProvider('refusals')]
    public function it_should_write_the_reason_of_a_refusal_on_the_error_output(array $input, string $reason): void
    {
        // GIVEN
        $tester = self::tester();
        $input = $this->withKeyFile($input, RfcVectors::jwkJson('rfc7515-a1'));

        // WHEN
        $tester->execute($input, ['capture_stderr_separately' => true]);

        // THEN
        self::assertSame(1, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertMatchesRegularExpression('/\A' . $reason . ': \S[^\n]*\n\z/', $tester->getErrorOutput());
    }

    /**
     * @return iterable<string, array{array<string, string|bool|null>}>
     */
    public static function invalidUsages(): iterable
    {
        yield 'neither key nor server key' => [['--alg' => 'ES256', '--typ' => 'JWT', 'claims' => '{}']];
        yield 'key and server key' => [['--key' => self::KEY_FILE, '--server-key' => true, '--alg' => 'HS256', '--typ' => 'JWT', 'claims' => '{}']];
        yield 'server key without an algorithm' => [['--server-key' => true, '--typ' => 'JWT', 'claims' => '{}']];
        yield 'server key with an empty algorithm' => [['--server-key' => true, '--alg' => '', '--typ' => 'JWT', 'claims' => '{}']];
        yield 'no key' => [['--alg' => 'HS256', '--typ' => 'JWT', 'claims' => '{}']];
        yield 'no claims' => [['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => 'JWT']];
        yield 'empty key' => [['--key' => '', '--alg' => 'HS256', '--typ' => 'JWT', 'claims' => '{}']];
        yield 'no type' => [['--key' => self::KEY_FILE, '--alg' => 'HS256', 'claims' => '{}']];
        yield 'absent key file' => [['--key' => self::ABSENT_KEY_FILE, '--alg' => 'HS256', '--typ' => 'JWT', 'claims' => '{}']];
        yield 'type without a value' => [['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => null, 'claims' => '{}']];
        yield 'key without a value' => [['--key' => null, '--alg' => 'HS256', '--typ' => 'JWT', 'claims' => '{}']];
    }

    /**
     * @param array<string, string|bool|null> $input
     */
    #[Test]
    #[DataProvider('invalidUsages')]
    public function it_should_refuse_an_invalid_usage(array $input): void
    {
        // GIVEN
        $tester = self::tester();
        $input = $this->withKeyFile($input, RfcVectors::jwkJson('rfc7515-a1'));

        // WHEN
        $tester->execute($input, ['capture_stderr_separately' => true]);

        // THEN
        self::assertSame(1, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertStringStartsWith('invalid_usage:', $tester->getErrorOutput());
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function refusalsWithASecretKey(): iterable
    {
        yield 'RSA key without qi' => [
            RfcVectors::jwkJson('rfc7515-a2', remove: ['qi']),
            ['--alg' => 'RS256', '--typ' => 'JWT', 'claims' => '{}'],
        ];
        yield 'oct key with RS256' => [
            RfcVectors::jwkJson('rfc7515-a1'),
            ['--alg' => 'RS256', '--typ' => 'JWT', 'claims' => '{}'],
        ];
        yield 'claims that are not JSON' => [
            RfcVectors::jwkJson('rfc7515-a1'),
            ['--alg' => 'HS256', '--typ' => 'JWT', 'claims' => 'pas du JSON'],
        ];
    }

    /**
     * @param array<string, string> $input
     */
    #[Test]
    #[DataProvider('refusalsWithASecretKey')]
    public function it_should_show_no_secret_member_of_the_key_in_a_refusal(string $jwk, array $input): void
    {
        // GIVEN
        $tester = self::tester();
        $input = ['--key' => $this->keyFile($jwk), ...$input];

        // WHEN
        $tester->execute($input, ['capture_stderr_separately' => true]);

        // THEN
        self::assertSame(1, $tester->getStatusCode());
        $outputs = $tester->getDisplay() . $tester->getErrorOutput();
        foreach (self::secretValues($jwk) as $secret) {
            self::assertStringNotContainsString($secret, $outputs);
        }
    }

    #[Test]
    public function it_should_write_the_reason_on_the_output_when_there_is_no_error_output(): void
    {
        // GIVEN
        $tester = self::tester();
        $keyFile = $this->keyFile(RfcVectors::jwkJson('rfc7515-a1'));

        // WHEN
        $tester->execute(['--key' => $keyFile, '--alg' => 'HS256', 'claims' => '{}']);

        // THEN
        self::assertSame(1, $tester->getStatusCode());
        self::assertStringStartsWith('invalid_usage:', $tester->getDisplay());
    }

    private static function tester(): CommandTester
    {
        return new CommandTester((new Application(self::bootKernel()))->find('app:jwt:sign'));
    }

    /**
     * @return list<string> each secret member of the JWK, in base64url and in decoded bytes
     */
    private static function secretValues(string $jwk): array
    {
        $members = json_decode($jwk, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($members);

        $secrets = [];
        foreach (array_intersect_key($members, array_flip(self::SECRET_MEMBERS)) as $value) {
            self::assertIsString($value);
            $secrets[] = $value;
            $secrets[] = (string) base64_decode(strtr($value, '-_', '+/'), true);
        }

        return $secrets;
    }

    /**
     * Creates a server key of the algorithm, and activates it before its announcement delay.
     *
     * @return string the kid of the key
     */
    private static function activeKey(Application $application, string $algorithm): string
    {
        $generation = new CommandTester($application->find('app:keys:generate'));
        $generation->execute(['algorithm' => $algorithm]);
        $kid = explode(' ', $generation->getDisplay())[0];
        (new CommandTester($application->find('app:keys:activate')))->execute(['--force' => true, 'kid' => $kid]);

        return $kid;
    }

    /**
     * @template T of string|bool|null
     *
     * @param array<string, T> $input
     *
     * @return array<string, string|T>
     */
    private function withKeyFile(array $input, string $jwk): array
    {
        if (($input['--key'] ?? null) === self::KEY_FILE) {
            $input['--key'] = $this->keyFile($jwk);
        }
        if (($input['--key'] ?? null) === self::ABSENT_KEY_FILE) {
            $input['--key'] = self::absentFile();
        }

        return $input;
    }

    /**
     * The path of a temporary file created then removed: it names no file, whatever the current directory.
     */
    private static function absentFile(): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'jwk');
        unlink($path);

        return $path;
    }

    private function keyFile(string $jwk): string
    {
        $keyFile = (string) tempnam(sys_get_temp_dir(), 'jwk');
        file_put_contents($keyFile, $jwk);
        $this->keyFiles[] = $keyFile;

        return $keyFile;
    }
}
