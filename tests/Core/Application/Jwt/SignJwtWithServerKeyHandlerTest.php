<?php

declare(strict_types=1);

namespace App\Tests\Core\Application\Jwt;

use App\Core\Application\Jwt\SignJwtWithServerKeyCommand;
use App\Core\Application\Jwt\SignJwtWithServerKeyHandler;
use App\Core\Application\Jwt\VerifyJwtWithKeySetHandler;
use App\Core\Application\Jwt\VerifyJwtWithKeySetQuery;
use App\Core\Application\Keys\ActivateKeyCommand;
use App\Core\Application\Keys\ActivateKeyHandler;
use App\Core\Application\Keys\GenerateKeyCommand;
use App\Core\Application\Keys\GenerateKeyHandler;
use App\Core\Domain\Keys\KeySeal;
use App\Core\Domain\Keys\ServerKey;
use App\Tests\Core\Domain\Keys\KeySealTest;
use App\Tests\Support\Jwt\RefusalCaptureTrait;
use App\Tests\TestDoubles\Core\Domain\Keys\InMemoryKeyStore;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class SignJwtWithServerKeyHandlerTest extends TestCase
{
    use RefusalCaptureTrait;

    // 2026-12-14T09:30:00Z.
    private const int T0 = 1797240600;

    // A test value, not a secret: the base64 of 32 bytes.
    private const string SECRET = 'KH4McUj15Nm0TnalnxUvXgXqBSCZ2Ji681nOLPDXE3k=';

    // Another valid test value: the base64 of 32 other bytes.
    private const string OTHER_SECRET = 'AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8=';

    // Ten days after T0.
    private const string CLAIMS = '{"iss":"https://as.example","exp":1798104600}';

    #[Test]
    public function it_should_sign_with_the_active_key_of_the_algorithm(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        $kid = self::activeKey($keys, $clock, 'ES256');
        $handler = self::handler($keys);

        // WHEN
        $jwt = $handler(new SignJwtWithServerKeyCommand('ES256', 'JWT', self::CLAIMS));

        // THEN
        $publicJwk = $keys->find($kid)?->publicJwk;
        self::assertIsString($publicJwk);
        $verified = (new VerifyJwtWithKeySetHandler($clock, new NullLogger()))(
            new VerifyJwtWithKeySetQuery($jwt, '{"keys":[' . $publicJwk . ']}', 'JWT', 'https://as.example', null),
        );
        self::assertSame($kid, $verified->header['kid'] ?? null);
        self::assertSame('ES256', $verified->header['alg'] ?? null);
        self::assertSame(self::CLAIMS, $verified->claimsJson);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function keysThatDoNotSign(): iterable
    {
        yield 'no key' => ['none', 'RS256'];
        yield 'announced RS256 key' => ['announced RS256', 'RS256'];
        yield 'retired RS256 key, whose successor was removed' => ['retired RS256', 'RS256'];
        yield 'active ES256 key' => ['active ES256', 'RS256'];
        yield 'active RS256 key, HS256 asked' => ['active RS256', 'HS256'];
        yield 'active RS256 key, rs256 asked' => ['active RS256', 'rs256'];
    }

    #[Test]
    #[DataProvider('keysThatDoNotSign')]
    public function it_should_refuse_to_sign_without_an_active_key_for_the_algorithm(string $keysGiven, string $algorithm): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        match ($keysGiven) {
            'announced RS256' => self::generate($keys, $clock, 'RS256'),
            'retired RS256' => self::retiredKeyAlone($keys, $clock, 'RS256'),
            'active ES256' => self::activeKey($keys, $clock, 'ES256'),
            'active RS256' => self::activeKey($keys, $clock, 'RS256'),
            default => null,
        };
        $handler = self::handler($keys);

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(new SignJwtWithServerKeyCommand($algorithm, 'JWT', self::CLAIMS)));

        // THEN
        self::assertSame('no_active_key', $refusal->reason);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function alterations(): iterable
    {
        yield 'another valid encryption secret' => ['other secret'];
        yield 'last byte of the sealed key changed' => ['last byte'];
        yield 'sealed key truncated to 10 bytes' => ['truncated'];
        yield 'sealed key of another RS256 key' => ['other key'];
        yield 'seal of the text "{}" under the same secret' => ['empty object'];
    }

    #[Test]
    #[DataProvider('alterations')]
    public function it_should_refuse_to_sign_with_a_sealed_key_that_does_not_open(string $alteration): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $kid = self::alteredActiveKey($keys, self::clock(), $alteration);
        $handler = self::handler($keys, secret: $alteration === 'other secret' ? self::OTHER_SECRET : self::SECRET);

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(new SignJwtWithServerKeyCommand('RS256', 'JWT', self::CLAIMS)));

        // THEN
        self::assertSame('unreadable_key', $refusal->reason);
        self::assertStringNotContainsString($kid, $refusal->getMessage());
    }

    #[Test]
    #[DataProviderExternal(KeySealTest::class, 'invalidEncryptionSecrets')]
    public function it_should_refuse_to_sign_with_an_invalid_encryption_secret(string $secret): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $clock = self::clock();
        self::retiredKeyAlone($keys, $clock, 'RS256');
        self::activeKey($keys, $clock, 'RS256');
        $handler = self::handler($keys, secret: $secret);

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(new SignJwtWithServerKeyCommand('RS256', 'JWT', self::CLAIMS)));

        // THEN
        self::assertSame('invalid_configuration', $refusal->reason);
    }

    #[Test]
    public function it_should_refuse_with_the_reason_of_the_first_failed_check(): void
    {
        // GIVEN
        $withoutActiveKey = new InMemoryKeyStore();
        $withActiveKey = new InMemoryKeyStore();
        self::activeKey($withActiveKey, self::clock(), 'RS256');
        $command = new SignJwtWithServerKeyCommand('RS256', 'J W T', self::CLAIMS);

        // WHEN
        $noActiveKey = self::captureJwtRefusal(static fn() => self::handler($withoutActiveKey, secret: '')($command));
        $invalidType = self::captureJwtRefusal(static fn() => self::handler($withActiveKey)($command));

        // THEN
        self::assertSame('no_active_key', $noActiveKey->reason);
        self::assertSame('invalid_type', $invalidType->reason);
    }

    #[Test]
    public function it_should_log_an_unreadable_key_as_an_error(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $kid = self::alteredActiveKey($keys, self::clock(), 'last byte');
        $logs = new TestHandler();
        $handler = self::handler($keys, $logs);

        // WHEN
        self::captureJwtRefusal(static fn() => $handler(new SignJwtWithServerKeyCommand('RS256', 'JWT', self::CLAIMS)));

        // THEN
        self::assertCount(1, $logs->getRecords());
        $record = $logs->getRecords()[0];
        self::assertSame(Level::Error, $record->level);
        self::assertSame($kid, $record->context['kid'] ?? null);
    }

    #[Test]
    public function it_should_log_neither_a_signature_nor_a_missing_active_key(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        self::activeKey($keys, self::clock(), 'RS256');
        $logs = new TestHandler();
        $handler = self::handler($keys, $logs);

        // WHEN
        $handler(new SignJwtWithServerKeyCommand('RS256', 'JWT', self::CLAIMS));
        self::captureJwtRefusal(static fn() => $handler(new SignJwtWithServerKeyCommand('ES256', 'JWT', self::CLAIMS)));

        // THEN
        self::assertCount(0, $logs->getRecords());
    }

    private static function clock(): MockClock
    {
        return new MockClock(new \DateTimeImmutable('@' . self::T0));
    }

    private static function handler(
        InMemoryKeyStore $keys,
        TestHandler $logs = new TestHandler(),
        string $secret = self::SECRET,
    ): SignJwtWithServerKeyHandler {
        return new SignJwtWithServerKeyHandler($keys, new Logger('app', [$logs]), $secret);
    }

    private static function generate(InMemoryKeyStore $keys, MockClock $clock, string $algorithm): string
    {
        return (new GenerateKeyHandler($keys, $clock, new NullLogger(), self::SECRET))(new GenerateKeyCommand($algorithm));
    }

    /**
     * Creates a key and activates it by forcing.
     */
    private static function activeKey(InMemoryKeyStore $keys, MockClock $clock, string $algorithm): string
    {
        $kid = self::generate($keys, $clock, $algorithm);
        (new ActivateKeyHandler($keys, $clock, new NullLogger(), 86400))(new ActivateKeyCommand($kid, true));

        return $kid;
    }

    /**
     * Stores a key retired an hour after its activation, with no active key beside it: the key that retired it is gone.
     */
    private static function retiredKeyAlone(InMemoryKeyStore $keys, MockClock $clock, string $algorithm): string
    {
        $kid = self::generate($keys, $clock, $algorithm);
        $key = $keys->find($kid);
        self::assertNotNull($key);
        $keys->add(self::withSealedKey($key, $key->sealedPrivateJwk, $key->createdAt + 60, $key->createdAt + 3600));

        return $kid;
    }

    /**
     * Creates an RS256 key, activates it by forcing, then alters what the store keeps of it.
     */
    private static function alteredActiveKey(InMemoryKeyStore $keys, MockClock $clock, string $alteration): string
    {
        $kid = self::activeKey($keys, $clock, 'RS256');
        $key = $keys->find($kid);
        self::assertNotNull($key);
        $sealed = $key->sealedPrivateJwk;
        $altered = match ($alteration) {
            'last byte' => substr($sealed, 0, -1) . \chr(\ord($sealed[-1]) ^ 0x01),
            'truncated' => substr($sealed, 0, 10),
            'other key' => $keys->find(self::generate($keys, $clock, 'RS256'))?->sealedPrivateJwk,
            'empty object' => (new KeySeal(self::SECRET))->seal('{}'),
            default => $sealed,
        };
        self::assertIsString($altered);
        $keys->add(self::withSealedKey($key, $altered, $key->activatedAt, $key->retiredAt));

        return $kid;
    }

    private static function withSealedKey(ServerKey $key, string $sealedPrivateJwk, ?int $activatedAt, ?int $retiredAt): ServerKey
    {
        return new ServerKey($key->kid, $key->algorithm, $key->publicJwk, $sealedPrivateJwk, $key->createdAt, $activatedAt, $retiredAt);
    }
}
