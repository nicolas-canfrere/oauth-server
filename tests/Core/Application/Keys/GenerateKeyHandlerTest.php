<?php

declare(strict_types=1);

namespace App\Tests\Core\Application\Keys;

use App\Core\Application\Keys\GenerateKeyCommand;
use App\Core\Application\Keys\GenerateKeyHandler;
use App\Core\Application\Keys\KeyRefusedException;
use App\Core\Domain\Jwt\Base64Url;
use App\Core\Domain\Jwt\Key;
use App\Core\Domain\Jwt\KeyGenerator;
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
use Symfony\Component\Clock\MockClock;

final class GenerateKeyHandlerTest extends TestCase
{
    use RefusalCaptureTrait;

    private const int NOW = 1797240600;

    // A test value, not a secret: the base64 of 32 bytes.
    private const string SECRET = 'KH4McUj15Nm0TnalnxUvXgXqBSCZ2Ji681nOLPDXE3k=';

    private const int NONCE_LENGTH = 24;

    #[Test]
    public function it_should_store_an_announced_key_created_at_the_current_instant(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $handler = self::handler($keys);

        // WHEN
        $kid = $handler(new GenerateKeyCommand('ES256'));

        // THEN
        $stored = $keys->find($kid);
        self::assertNotNull($stored);
        self::assertSame($kid, $stored->kid);
        self::assertSame('ES256', $stored->algorithm);
        self::assertSame(self::NOW, $stored->createdAt);
        self::assertNull($stored->activatedAt);
        self::assertNull($stored->retiredAt);
        $publicKey = Key::fromJwk($stored->publicJwk, null);
        self::assertSame($kid, $publicKey->kid());
        self::assertSame($kid, $publicKey->thumbprint());
        self::assertFalse($publicKey->canSign());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function algorithmsWithoutServerKey(): iterable
    {
        yield 'HS256' => ['HS256'];
        yield 'none' => ['none'];
        yield 'rs256' => ['rs256'];
        yield 'PS256' => ['PS256'];
    }

    #[Test]
    #[DataProvider('algorithmsWithoutServerKey')]
    public function it_should_refuse_an_algorithm_that_has_no_server_key(string $algorithm): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $handler = self::handler($keys);

        // WHEN
        $refusal = self::captureKeyRefusal(static fn() => $handler(new GenerateKeyCommand($algorithm)));

        // THEN
        self::assertSame('unsupported_algorithm', $refusal->reason);
        self::assertCount(0, $keys);
    }

    #[Test]
    public function it_should_store_the_private_jwk_sealed_and_nowhere_in_clear(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $handler = self::handler($keys);

        // WHEN
        $kid = $handler(new GenerateKeyCommand('RS256'));

        // THEN
        $stored = $keys->find($kid);
        self::assertNotNull($stored);
        $secret = sodium_base642bin(self::SECRET, SODIUM_BASE64_VARIANT_ORIGINAL);
        $nonce = substr($stored->sealedPrivateJwk, 0, self::NONCE_LENGTH);
        $privateJwk = sodium_crypto_secretbox_open(substr($stored->sealedPrivateJwk, self::NONCE_LENGTH), $nonce, $secret);
        self::assertIsString($privateJwk);
        self::assertSame(self::NONCE_LENGTH + \strlen(sodium_crypto_secretbox($privateJwk, $nonce, $secret)), \strlen($stored->sealedPrivateJwk));
        self::assertSame($kid, Key::fromJwk($privateJwk, null)->thumbprint());
        /** @var array<string, string> $members */
        $members = json_decode($privateJwk, true, flags: \JSON_THROW_ON_ERROR);
        foreach (['d', 'p', 'q', 'dp', 'dq', 'qi'] as $member) {
            $bytes = Base64Url::decode($members[$member]);
            self::assertIsString($bytes);
            foreach ([$stored->sealedPrivateJwk, $stored->publicJwk] as $storedText) {
                self::assertStringNotContainsString($members[$member], $storedText);
                self::assertStringNotContainsString($bytes, $storedText);
            }
        }
    }

    #[Test]
    public function it_should_seal_two_keys_with_different_nonces(): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $handler = self::handler($keys);
        $firstKid = $handler(new GenerateKeyCommand('ES256'));

        // WHEN
        $secondKid = $handler(new GenerateKeyCommand('ES256'));

        // THEN
        $first = $keys->find($firstKid);
        $second = $keys->find($secondKid);
        self::assertNotNull($first);
        self::assertNotNull($second);
        self::assertNotSame(
            substr($first->sealedPrivateJwk, 0, self::NONCE_LENGTH),
            substr($second->sealedPrivateJwk, 0, self::NONCE_LENGTH),
        );
    }

    #[Test]
    #[DataProviderExternal(KeySealTest::class, 'invalidEncryptionSecrets')]
    public function it_should_refuse_to_create_a_key_with_an_invalid_encryption_secret(string $secret): void
    {
        // GIVEN
        $keys = new InMemoryKeyStore();
        $handler = self::handler($keys, secret: $secret);

        // WHEN
        $refusal = self::captureKeyRefusal(static fn() => $handler(new GenerateKeyCommand('ES256')));

        // THEN
        self::assertSame('invalid_configuration', $refusal->reason);
        self::assertCount(0, $keys);
    }

    #[Test]
    public function it_should_check_the_algorithm_before_the_encryption_secret(): void
    {
        // GIVEN
        $handler = self::handler(new InMemoryKeyStore(), secret: '');

        // WHEN
        $refusal = self::captureKeyRefusal(static fn() => $handler(new GenerateKeyCommand('HS256')));

        // THEN
        self::assertSame('unsupported_algorithm', $refusal->reason);
    }

    #[Test]
    public function it_should_log_the_creation_of_a_key(): void
    {
        // GIVEN
        $logs = new TestHandler();
        $handler = self::handler(new InMemoryKeyStore(), $logs);

        // WHEN
        $kid = $handler(new GenerateKeyCommand('RS256'));

        // THEN
        self::assertCount(1, $logs->getRecords());
        $record = $logs->getRecords()[0];
        self::assertSame(Level::Info, $record->level);
        self::assertSame($kid, $record->context['kid'] ?? null);
        self::assertSame('RS256', $record->context['algorithm'] ?? null);
    }

    #[Test]
    public function it_should_keep_the_message_of_the_refusal_of_the_domain(): void
    {
        // GIVEN
        $handler = self::handler(new InMemoryKeyStore());
        $domainRefusal = self::captureRefusal(static fn() => KeyGenerator::generate('HS256'));

        // WHEN
        $refusal = self::captureKeyRefusal(static fn() => $handler(new GenerateKeyCommand('HS256')));

        // THEN
        self::assertSame($domainRefusal->getMessage(), $refusal->getMessage());
    }

    private static function handler(
        InMemoryKeyStore $keys,
        TestHandler $logs = new TestHandler(),
        string $secret = self::SECRET,
    ): GenerateKeyHandler {
        return new GenerateKeyHandler(
            $keys,
            new MockClock(new \DateTimeImmutable('@' . self::NOW)),
            new Logger('app', [$logs]),
            $secret,
        );
    }

    private static function captureKeyRefusal(callable $action): KeyRefusedException
    {
        return self::captureRefusalOf($action, KeyRefusedException::class);
    }
}
