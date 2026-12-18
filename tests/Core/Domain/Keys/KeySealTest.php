<?php

declare(strict_types=1);

namespace App\Tests\Core\Domain\Keys;

use App\Core\Domain\Jwt\Key;
use App\Core\Domain\Jwt\KeyGenerator;
use App\Core\Domain\Jwt\RefusalReason;
use App\Core\Domain\Keys\KeySeal;
use App\Tests\Support\Jwt\RefusalCaptureTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class KeySealTest extends TestCase
{
    use RefusalCaptureTrait;

    // Two test values, not secrets: the base64 of 32 bytes each.
    private const string SECRET = 'KH4McUj15Nm0TnalnxUvXgXqBSCZ2Ji681nOLPDXE3k=';

    private const string OTHER_SECRET = 'WuA73c8dp1RklKfG6lhyObIiGd1v9deKDvfJvbSmkoQ=';

    #[Test]
    public function it_should_open_what_it_sealed(): void
    {
        // GIVEN
        $seal = new KeySeal(self::SECRET);
        $jwk = KeyGenerator::generate('ES256');
        $kid = Key::fromJwk($jwk, null)->thumbprint();

        // WHEN
        $key = $seal->open($seal->seal($jwk), $kid);

        // THEN
        self::assertSame($kid, $key->thumbprint());
        self::assertTrue($key->canSign());
    }

    /**
     * @return iterable<string, array{\Closure(string): string}>
     */
    public static function sealedKeysThatAreNotTheKeyOfTheirKid(): iterable
    {
        yield 'sealed under another valid secret' => [
            static fn(string $jwk): string => (new KeySeal(self::OTHER_SECRET))->seal($jwk),
        ];
        yield 'last byte changed' => [
            static function (string $jwk): string {
                $sealed = (new KeySeal(self::SECRET))->seal($jwk);

                return substr($sealed, 0, -1) . (substr($sealed, -1) ^ "\x01");
            },
        ];
        yield 'truncated to 10 bytes' => [
            static fn(string $jwk): string => substr((new KeySeal(self::SECRET))->seal($jwk), 0, 10),
        ];
        yield 'seal of the text {}' => [
            static fn(string $jwk): string => (new KeySeal(self::SECRET))->seal('{}'),
        ];
        yield 'seal of another key' => [
            static fn(string $jwk): string => (new KeySeal(self::SECRET))->seal(KeyGenerator::generate('ES256')),
        ];
    }

    /**
     * @param \Closure(string): string $sealedFor
     */
    #[Test]
    #[DataProvider('sealedKeysThatAreNotTheKeyOfTheirKid')]
    public function it_should_refuse_a_sealed_key_that_is_not_the_key_of_its_kid(\Closure $sealedFor): void
    {
        // GIVEN
        $seal = new KeySeal(self::SECRET);
        $jwk = KeyGenerator::generate('ES256');
        $kid = Key::fromJwk($jwk, null)->thumbprint();
        $sealed = $sealedFor($jwk);

        // WHEN
        $refusal = self::captureRefusal(static fn() => $seal->open($sealed, $kid));

        // THEN
        self::assertSame(RefusalReason::UnreadableKey, $refusal->reason);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidEncryptionSecrets(): iterable
    {
        yield 'empty' => [''];
        yield 'base64 of 31 bytes' => [base64_encode(str_repeat("\x2a", 31))];
        yield 'base64 of 33 bytes' => [base64_encode(str_repeat("\x2a", 33))];
        yield 'base64 of 32 bytes, without its padding' => [rtrim(base64_encode(str_repeat("\x2a", 32)), '=')];
        // 0xFB bytes encode as "-_v7" in base64url.
        yield 'base64url of 32 bytes, without padding, with a "-"' => [sodium_bin2base64(str_repeat("\xfb", 32), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING)];
        yield '44 characters "!"' => [str_repeat('!', 44)];
    }

    #[Test]
    #[DataProvider('invalidEncryptionSecrets')]
    public function it_should_refuse_an_encryption_secret_that_is_not_the_base64_of_32_bytes(string $secret): void
    {
        // WHEN
        $refusal = self::captureRefusal(static fn() => new KeySeal($secret));

        // THEN
        self::assertSame(RefusalReason::InvalidConfiguration, $refusal->reason);
    }
}
