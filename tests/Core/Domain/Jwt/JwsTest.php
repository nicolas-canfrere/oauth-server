<?php

declare(strict_types=1);

namespace App\Tests\Core\Domain\Jwt;

use App\Core\Domain\Jwt\Jws;
use App\Core\Domain\Jwt\Key;
use App\Tests\Support\Jwt\RfcVectors;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class JwsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rfcVectors(): iterable
    {
        yield 'rfc7515-a1' => ['rfc7515-a1', 'HS256'];
        yield 'rfc7515-a2' => ['rfc7515-a2', 'RS256'];
        yield 'rfc7515-a3' => ['rfc7515-a3', 'ES256'];
        yield 'rfc7520-41' => ['rfc7520-41', 'RS256'];
        yield 'rfc7520-44' => ['rfc7520-44', 'HS256'];
    }

    /**
     * An `oct` key has no private member to remove: its JWK stays whole.
     */
    #[Test]
    #[DataProvider('rfcVectors')]
    public function it_should_accept_the_jws_of_an_rfc_vector_and_return_its_payload(string $vector, string $algorithm): void
    {
        // GIVEN
        $key = Key::fromJwk(RfcVectors::publicJwkJson($vector), $algorithm);
        $token = RfcVectors::token($vector);

        // WHEN
        $jws = Jws::verify($token, $key);

        // THEN
        self::assertSame(self::payload($token), $jws->payload);
    }

    #[Test]
    public function it_should_accept_the_jws_of_an_rfc_vector_with_the_whole_private_rsa_key(): void
    {
        // GIVEN
        $key = Key::fromJwk(RfcVectors::jwkJson('rfc7515-a2'), 'RS256');
        $token = RfcVectors::token('rfc7515-a2');

        // WHEN
        $jws = Jws::verify($token, $key);

        // THEN
        self::assertSame(self::payload($token), $jws->payload);
    }

    private static function payload(string $token): string
    {
        return (string) base64_decode(strtr(explode('.', $token)[1], '-_', '+/'), true);
    }
}
