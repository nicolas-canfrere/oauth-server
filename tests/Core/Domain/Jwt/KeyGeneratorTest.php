<?php

declare(strict_types=1);

namespace App\Tests\Core\Domain\Jwt;

use App\Core\Domain\Jwt\Algorithm;
use App\Core\Domain\Jwt\Base64Url;
use App\Core\Domain\Jwt\Key;
use App\Core\Domain\Jwt\KeyGenerator;
use App\Core\Domain\Jwt\RefusalReason;
use App\Tests\Support\Jwt\PaddedEcKeys;
use App\Tests\Support\Jwt\RefusalCaptureTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class KeyGeneratorTest extends TestCase
{
    use RefusalCaptureTrait;

    /**
     * @return iterable<string, array{Algorithm, string, list<string>, callable(array<string, string>): void}>
     */
    public static function generatedKeys(): iterable
    {
        yield 'RS256' => [
            Algorithm::RS256,
            'RSA',
            ['kty', 'use', 'alg', 'kid', 'n', 'e', 'd', 'p', 'q', 'dp', 'dq', 'qi'],
            static function (array $members): void {
                self::assertSame('AQAB', $members['e']);
                self::assertIsString($members['n']);
                $modulus = (string) Base64Url::decode($members['n']);
                self::assertSame(256, \strlen($modulus));
                self::assertGreaterThanOrEqual(0x80, \ord($modulus[0]));
            },
        ];
        yield 'ES256' => [
            Algorithm::ES256,
            'EC',
            ['kty', 'use', 'alg', 'kid', 'crv', 'x', 'y', 'd'],
            static function (array $members): void {
                self::assertSame('P-256', $members['crv']);
            },
        ];
    }

    /**
     * @param list<string>                          $expectedMembers
     * @param callable(array<string, string>): void $assertShape
     */
    #[Test]
    #[DataProvider('generatedKeys')]
    public function it_should_generate_a_private_jwk_that_loads_signs_and_verifies(
        Algorithm $algorithm,
        string $keyType,
        array $expectedMembers,
        callable $assertShape,
    ): void {
        // WHEN
        $jwk = KeyGenerator::generate($algorithm->value);

        // THEN
        self::assertStringNotContainsString(' ', $jwk);
        /** @var array<string, string> $members */
        $members = json_decode($jwk, true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame($expectedMembers, array_keys($members));
        self::assertSame($keyType, $members['kty']);
        self::assertSame('sig', $members['use']);
        self::assertSame($algorithm->value, $members['alg']);
        $assertShape($members);
        $key = Key::fromJwk($jwk, null);
        self::assertSame($algorithm, $key->algorithm());
        self::assertTrue($key->canSign());
        self::assertTrue($key->canVerify());
        self::assertSame($members['kid'], $key->thumbprint());
        self::assertTrue($key->verify('a.b', $key->sign('a.b')));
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
    public function it_should_refuse_to_generate_a_key_for_an_algorithm_without_a_server_key(string $algorithm): void
    {
        // WHEN
        $refusal = self::captureRefusal(static fn() => KeyGenerator::generate($algorithm));

        // THEN
        self::assertSame(RefusalReason::UnsupportedAlgorithm, $refusal->reason);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function paddedEcKeys(): iterable
    {
        foreach (PaddedEcKeys::all() as $name => $key) {
            yield $name => [$key['pem'], $key['x'], $key['y'], $key['d']];
        }
    }

    #[Test]
    #[DataProvider('paddedEcKeys')]
    public function it_should_pad_a_short_ec_value_to_32_bytes(string $pem, string $x, string $y, string $d): void
    {
        // GIVEN
        $openSslKey = openssl_pkey_get_private($pem);
        self::assertNotFalse($openSslKey);

        // WHEN
        $jwk = KeyGenerator::privateJwk($openSslKey, Algorithm::ES256);

        // THEN
        /** @var array<string, string> $members */
        $members = json_decode($jwk, true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame($x, $members['x']);
        self::assertSame($y, $members['y']);
        self::assertSame($d, $members['d']);
        $key = Key::fromJwk($jwk, null);
        self::assertTrue($key->canSign());
        self::assertTrue($key->verify('a.b', $key->sign('a.b')));
    }
}
