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
        yield 'rfc7520-44' => ['rfc7520-44', 'HS256'];
    }

    #[Test]
    #[DataProvider('rfcVectors')]
    public function it_should_accept_the_jws_of_an_rfc_vector_and_return_its_payload(string $vector, string $algorithm): void
    {
        // GIVEN
        $key = Key::fromJwk(RfcVectors::jwkJson($vector), $algorithm);
        $token = RfcVectors::token($vector);

        // WHEN
        $jws = Jws::verify($token, $key);

        // THEN
        self::assertSame(base64_decode(strtr(explode('.', $token)[1], '-_', '+/'), true), $jws->payload);
    }
}
