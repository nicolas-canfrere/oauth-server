<?php

declare(strict_types=1);

namespace App\Tests\UserInterface\Cli;

use App\Core\Domain\Jwt\Key;
use App\Tests\Support\Jwt\RfcVectors;
use App\Tests\Support\Jwt\TokenForge;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;

final class VerifyJwtConsoleCommandTest extends KernelTestCase
{
    // Stands, in the input of a data provider, for the path of a file that holds the JWK of the vector rfc7515-a1.
    private const string KEY_FILE = '<key file>';

    // Stands, in the input of a data provider, for the path of a file that holds a JWK Set with the public key of the
    // vector rfc7515-a2.
    private const string KEY_SET_FILE = '<key set file>';

    // One second before the `exp` of the JWS of the vector rfc7515-a1.
    private const int NOW = 1300819379;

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

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function roundTrips(): iterable
    {
        yield 'HS256 with the same JWK' => ['rfc7515-a1', 'HS256', RfcVectors::jwkJson('rfc7515-a1')];
        yield 'RS256 with the public form of the key' => [
            'rfc7515-a2',
            'RS256',
            Key::fromJwk(RfcVectors::jwkJson('rfc7515-a2'), 'RS256')->publicJwk(),
        ];
        yield 'ES256 with the public form of the key' => [
            'rfc7515-a3',
            'ES256',
            Key::fromJwk(RfcVectors::jwkJson('rfc7515-a3'), 'ES256')->publicJwk(),
        ];
    }

    #[Test]
    #[DataProvider('roundTrips')]
    public function it_should_write_the_header_and_the_claims_of_a_jwt_signed_by_the_sign_command(
        string $vector,
        string $algorithm,
        string $verificationJwk,
    ): void {
        // GIVEN
        $application = self::application(1300000000);
        $signer = new CommandTester($application->find('app:jwt:sign'));
        $signer->execute(
            [
                '--key' => $this->keyFile(RfcVectors::jwkJson($vector)),
                '--alg' => $algorithm,
                '--typ' => 'at+jwt',
                'claims' => '{"iss":"https://as.example","aud":"api","exp":1300000060}',
            ],
            ['capture_stderr_separately' => true],
        );
        $verifier = new CommandTester($application->find('app:jwt:verify'));

        // WHEN
        $verifier->execute(
            [
                '--key' => $this->keyFile($verificationJwk),
                '--alg' => $algorithm,
                '--typ' => 'at+jwt',
                '--iss' => 'https://as.example',
                '--aud' => 'api',
                'token' => rtrim($signer->getDisplay(), "\n"),
            ],
            ['capture_stderr_separately' => true],
        );

        // THEN
        self::assertSame(0, $signer->getStatusCode());
        self::assertMatchesRegularExpression('/\A[\w-]+\.[\w-]+\.[\w-]+\n\z/', $signer->getDisplay());
        self::assertSame(0, $verifier->getStatusCode());
        self::assertSame(
            '{"alg":"' . $algorithm . '","typ":"at+jwt"}' . "\n" . '{"iss":"https://as.example","aud":"api","exp":1300000060}' . "\n",
            $verifier->getDisplay(),
        );
    }

    #[Test]
    public function it_should_refuse_a_jwt_signed_with_another_key(): void
    {
        // GIVEN
        $application = self::application();
        $signer = new CommandTester($application->find('app:jwt:sign'));
        $signer->execute(
            ['--key' => $this->keyFile(RfcVectors::jwkJson('rfc7515-a1')), '--alg' => 'HS256', '--typ' => 'JWT', 'claims' => '{"iss":"joe"}'],
            ['capture_stderr_separately' => true],
        );
        $verifier = new CommandTester($application->find('app:jwt:verify'));

        // WHEN
        $verifier->execute(
            [
                '--key' => $this->keyFile(RfcVectors::jwkJson('rfc7520-44')),
                '--typ' => 'JWT',
                '--iss' => 'joe',
                '--no-aud' => true,
                '--no-exp' => true,
                'token' => rtrim($signer->getDisplay(), "\n"),
            ],
            ['capture_stderr_separately' => true],
        );

        // THEN
        self::assertSame(0, $signer->getStatusCode());
        self::assertSame(1, $verifier->getStatusCode());
        self::assertSame('', $verifier->getDisplay());
        self::assertStringStartsWith('invalid_signature:', $verifier->getErrorOutput());
    }

    #[Test]
    public function it_should_write_the_header_and_the_claims_of_a_jwt_verified_with_a_jwk_set(): void
    {
        // GIVEN
        $application = self::application();
        $claims = '{"iss":"https://as.example","exp":1300819440}';
        $token = TokenForge::rsa('rfc7515-a2', '{"alg":"RS256","typ":"JWT","kid":"r"}', $claims, \OPENSSL_ALGO_SHA256);
        $publicJwk = Key::fromJwk(RfcVectors::jwkJson('rfc7515-a2', ['kid' => 'r']), 'RS256')->publicJwk();
        $expectations = ['--typ' => 'JWT', '--iss' => 'https://as.example', '--no-aud' => true, 'token' => $token];
        $withKey = new CommandTester($application->find('app:jwt:verify'));
        $withKey->execute(['--key' => $this->keyFile($publicJwk), ...$expectations], ['capture_stderr_separately' => true]);
        $withKeySet = new CommandTester($application->find('app:jwt:verify'));

        // WHEN
        $withKeySet->execute(
            ['--jwks' => $this->keyFile('{"keys":[' . $publicJwk . ']}'), ...$expectations],
            ['capture_stderr_separately' => true],
        );

        // THEN
        self::assertSame(0, $withKeySet->getStatusCode());
        self::assertSame('{"alg":"RS256","typ":"JWT","kid":"r"}' . "\n" . $claims . "\n", $withKeySet->getDisplay());
        self::assertSame('', $withKeySet->getErrorOutput());
        self::assertSame(0, $withKey->getStatusCode());
        self::assertSame($withKey->getDisplay(), $withKeySet->getDisplay());
    }

    #[Test]
    public function it_should_write_the_reason_of_a_refused_jwk_set_on_the_error_output(): void
    {
        // GIVEN
        $tester = self::tester();

        // WHEN
        $tester->execute(
            [
                '--jwks' => $this->keyFile('{"keys":7}'),
                '--typ' => 'JWT',
                '--iss' => 'joe',
                '--no-aud' => true,
                'token' => RfcVectors::token('rfc7515-a1'),
            ],
            ['capture_stderr_separately' => true],
        );

        // THEN
        self::assertSame(1, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertStringStartsWith('malformed_key_set:', $tester->getErrorOutput());
    }

    #[Test]
    public function it_should_write_the_header_and_the_claims_without_reading_console_tags_in_them(): void
    {
        // GIVEN
        $tester = self::tester();
        $token = TokenForge::hs256('rfc7515-a1', '{"alg":"HS256","typ":"JWT"}', '{"note":"<info>x</info>"}');

        // WHEN
        $tester->execute(
            [
                '--key' => $this->keyFile(RfcVectors::jwkJson('rfc7515-a1')),
                '--alg' => 'HS256',
                '--typ' => 'JWT',
                '--no-iss' => true,
                '--no-aud' => true,
                '--no-exp' => true,
                'token' => $token,
            ],
            ['capture_stderr_separately' => true],
        );

        // THEN
        self::assertSame(0, $tester->getStatusCode());
        self::assertSame('{"alg":"HS256","typ":"JWT"}' . "\n" . '{"note":"<info>x</info>"}' . "\n", $tester->getDisplay());
    }

    /**
     * @return iterable<string, array{array<string, string|bool>, string}>
     */
    public static function refusals(): iterable
    {
        $jws = RfcVectors::token('rfc7515-a1');

        yield 'alg none' => [
            ['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => 'JWT', '--iss' => 'joe', '--no-aud' => true, 'token' => 'eyJhbGciOiJub25lIn0.e30.'],
            'algorithm_mismatch',
        ];
        yield 'another issuer' => [
            ['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => 'JWT', '--iss' => 'eve', '--no-aud' => true, 'token' => $jws],
            'issuer_mismatch',
        ];
        yield 'leeway above 300' => [
            ['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => 'JWT', '--iss' => 'joe', '--no-aud' => true, '--leeway' => '301', 'token' => $jws],
            'invalid_expectations',
        ];
        yield 'RS256 with an oct key' => [
            ['--key' => self::KEY_FILE, '--alg' => 'RS256', '--typ' => 'JWT', '--iss' => 'joe', '--no-aud' => true, 'token' => $jws],
            'key_algorithm_mismatch',
        ];
        yield 'empty type' => [
            ['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => '', '--no-iss' => true, '--no-aud' => true, 'token' => $jws],
            'invalid_expectations',
        ];
        yield 'empty issuer' => [
            ['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => 'JWT', '--iss' => '', '--no-aud' => true, 'token' => $jws],
            'invalid_expectations',
        ];
    }

    /**
     * @param array<string, string|bool> $input
     */
    #[Test]
    #[DataProvider('refusals')]
    public function it_should_write_the_reason_of_a_refusal_on_the_error_output(array $input, string $reason): void
    {
        // GIVEN
        $tester = self::tester();
        $input = $this->withKeyFile($input);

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
        yield 'no token' => [['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => 'JWT', '--no-iss' => true, '--no-aud' => true]];
        yield 'no key' => [['--alg' => 'HS256', '--typ' => 'JWT', '--no-iss' => true, '--no-aud' => true, 'token' => 'a.b.c']];
        yield 'no type' => [['--key' => self::KEY_FILE, '--alg' => 'HS256', '--no-iss' => true, '--no-aud' => true, 'token' => 'a.b.c']];
        yield 'neither issuer nor its dispensation' => [['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => 'JWT', '--no-aud' => true, 'token' => 'a.b.c']];
        yield 'neither audience nor its dispensation' => [['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => 'JWT', '--no-iss' => true, 'token' => 'a.b.c']];
        yield 'issuer and its dispensation' => [
            ['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => 'JWT', '--iss' => 'joe', '--no-iss' => true, '--no-aud' => true, 'token' => 'a.b.c'],
        ];
        yield 'audience and its dispensation' => [
            ['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => 'JWT', '--no-iss' => true, '--aud' => 'api', '--no-aud' => true, 'token' => 'a.b.c'],
        ];
        yield 'leeway that is not a number' => [
            ['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => 'JWT', '--no-iss' => true, '--no-aud' => true, '--leeway' => 'abc', 'token' => 'a.b.c'],
        ];
        yield 'leeway that is not an integer' => [
            ['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => 'JWT', '--no-iss' => true, '--no-aud' => true, '--leeway' => '1.5', 'token' => 'a.b.c'],
        ];
        yield 'absent key file' => [
            ['--key' => 'absent.json', '--alg' => 'HS256', '--typ' => 'JWT', '--no-iss' => true, '--no-aud' => true, 'token' => 'a.b.c'],
        ];
        yield 'type without a value' => [
            ['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => null, '--no-iss' => true, '--no-aud' => true, 'token' => 'a.b.c'],
        ];
        yield 'issuer without a value' => [
            ['--key' => self::KEY_FILE, '--alg' => 'HS256', '--typ' => 'JWT', '--iss' => null, '--no-aud' => true, 'token' => 'a.b.c'],
        ];
        yield 'neither key nor key set' => [['--typ' => 'JWT', '--no-iss' => true, '--no-aud' => true, 'token' => 'a.b.c']];
        yield 'key and key set' => [
            ['--key' => self::KEY_FILE, '--jwks' => self::KEY_SET_FILE, '--typ' => 'JWT', '--no-iss' => true, '--no-aud' => true, 'token' => 'a.b.c'],
        ];
        yield 'key set with an algorithm' => [
            ['--jwks' => self::KEY_SET_FILE, '--alg' => 'RS256', '--typ' => 'JWT', '--no-iss' => true, '--no-aud' => true, 'token' => 'a.b.c'],
        ];
        yield 'absent key set file' => [
            ['--jwks' => 'absent.json', '--typ' => 'JWT', '--no-iss' => true, '--no-aud' => true, 'token' => 'a.b.c'],
        ];
        yield 'key set without a value' => [['--jwks' => null, '--typ' => 'JWT', '--no-iss' => true, '--no-aud' => true, 'token' => 'a.b.c']];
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
        $input = $this->withKeyFile($input);

        // WHEN
        $tester->execute($input, ['capture_stderr_separately' => true]);

        // THEN
        self::assertSame(1, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertStringStartsWith('invalid_usage:', $tester->getErrorOutput());
    }

    #[Test]
    public function it_should_use_the_default_leeway_for_a_leeway_without_a_value(): void
    {
        // GIVEN
        // Ten seconds after the `exp` of the JWS: within the default leeway of 30 seconds, not within 0.
        $tester = self::tester(self::NOW + 11);

        // WHEN
        $tester->execute(
            [
                '--key' => $this->keyFile(RfcVectors::jwkJson('rfc7515-a1')),
                '--alg' => 'HS256',
                '--typ' => 'JWT',
                '--iss' => 'joe',
                '--no-aud' => true,
                '--leeway' => null,
                'token' => RfcVectors::token('rfc7515-a1'),
            ],
            ['capture_stderr_separately' => true],
        );

        // THEN
        self::assertSame(0, $tester->getStatusCode());
        self::assertSame('', $tester->getErrorOutput());
    }

    #[Test]
    public function it_should_show_no_secret_member_of_the_key_in_a_refusal(): void
    {
        // GIVEN
        $tester = self::tester();
        $jwk = RfcVectors::jwkJson('rfc7515-a3', set: ['d' => RfcVectors::b64(str_repeat("\x01", 32))]);

        // WHEN
        $tester->execute(
            ['--key' => $this->keyFile($jwk), '--alg' => 'ES256', '--typ' => 'JWT', '--no-iss' => true, '--no-aud' => true, 'token' => 'x.y.z'],
            ['capture_stderr_separately' => true],
        );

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
        $tester->execute(['--key' => $keyFile, '--alg' => 'HS256', '--no-iss' => true, '--no-aud' => true, 'token' => 'a.b.c']);

        // THEN
        self::assertSame(1, $tester->getStatusCode());
        self::assertStringStartsWith('invalid_usage:', $tester->getDisplay());
    }

    #[Test]
    public function it_should_log_the_reason_of_a_refusal_on_the_app_channel(): void
    {
        // GIVEN
        $tester = self::tester();
        $logs = new TestHandler();
        self::getContainer()->get('monolog.logger')->pushHandler($logs);

        // WHEN
        $tester->execute(
            [
                '--key' => $this->keyFile(RfcVectors::jwkJson('rfc7515-a1')),
                '--alg' => 'HS256',
                '--typ' => 'JWT',
                '--iss' => 'joe',
                '--no-aud' => true,
                'token' => 'eyJhbGciOiJub25lIn0.e30.',
            ],
            ['capture_stderr_separately' => true],
        );

        // THEN
        $records = array_values(array_filter(
            $logs->getRecords(),
            static fn(LogRecord $record): bool => $record->channel === 'app',
        ));
        self::assertCount(1, $records);
        self::assertSame(Level::Info, $records[0]->level);
        self::assertSame(['reason' => 'algorithm_mismatch'], $records[0]->context);
    }

    /**
     * Boots the kernel, with the current instant of the clock set to `$now`.
     */
    private static function application(int $now = self::NOW): Application
    {
        $kernel = self::bootKernel();
        self::getContainer()->set('clock', new MockClock(new \DateTimeImmutable('@' . $now)));

        return new Application($kernel);
    }

    private static function tester(int $now = self::NOW): CommandTester
    {
        return new CommandTester(self::application($now)->find('app:jwt:verify'));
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
     * @template T of string|bool|null
     *
     * @param array<string, T> $input
     *
     * @return array<string, string|T>
     */
    private function withKeyFile(array $input): array
    {
        if (($input['--key'] ?? null) === self::KEY_FILE) {
            $input['--key'] = $this->keyFile(RfcVectors::jwkJson('rfc7515-a1'));
        }
        if (($input['--jwks'] ?? null) === self::KEY_SET_FILE) {
            $input['--jwks'] = $this->keyFile('{"keys":[' . RfcVectors::publicJwkJson('rfc7515-a2') . ']}');
        }

        return $input;
    }

    private function keyFile(string $jwk): string
    {
        $keyFile = (string) tempnam(sys_get_temp_dir(), 'jwk');
        file_put_contents($keyFile, $jwk);
        $this->keyFiles[] = $keyFile;

        return $keyFile;
    }
}
