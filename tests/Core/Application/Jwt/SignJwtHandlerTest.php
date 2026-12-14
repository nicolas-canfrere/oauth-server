<?php

declare(strict_types=1);

namespace App\Tests\Core\Application\Jwt;

use App\Core\Application\Jwt\SignJwtCommand;
use App\Core\Application\Jwt\SignJwtHandler;
use App\Core\Application\Jwt\VerifyJwtHandler;
use App\Core\Application\Jwt\VerifyJwtQuery;
use App\Core\Domain\Jwt\Algorithm;
use App\Core\Domain\Jwt\Key;
use App\Tests\Support\Jwt\RefusalCaptureTrait;
use App\Tests\Support\Jwt\RfcVectors;
use App\Tests\Support\Jwt\TokenForge;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class SignJwtHandlerTest extends TestCase
{
    use RefusalCaptureTrait;

    #[Test]
    public function it_should_sign_a_jwt_with_the_exact_header_and_the_claims_as_given(): void
    {
        // GIVEN
        $handler = new SignJwtHandler();

        // WHEN
        $jwt = $handler(self::command('JWT', '{"iss":"joe","exp":1300819380}'));

        // THEN
        self::assertSame(
            'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpc3MiOiJqb2UiLCJleHAiOjEzMDA4MTkzODB9.vtajAuiiED5N1IlkJw6biq1sZzHqaV69C97gFipZlqk',
            $jwt,
        );
    }

    #[Test]
    public function it_should_not_rewrite_the_claims(): void
    {
        // GIVEN
        $handler = new SignJwtHandler();

        // WHEN
        $jwt = $handler(self::command('JWT', '{ "a" : {} ,"b":[] }'));

        // THEN
        self::assertSame(RfcVectors::b64('{ "a" : {} ,"b":[] }'), explode('.', $jwt)[1]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedTypes(): iterable
    {
        yield 'empty' => [''];
        yield 'application/jwt' => ['application/jwt'];
        yield 'text/jwt' => ['text/jwt'];
        yield 'space' => ['at jwt'];
        yield 'double quote' => ['a"b'];
        yield 'non-ASCII letter' => ['jwté'];
        yield 'trailing line feed' => ["JWT\n"];
    }

    #[Test]
    #[DataProvider('refusedTypes')]
    public function it_should_refuse_a_type_outside_of_the_restricted_alphabet(string $type): void
    {
        // GIVEN
        $handler = new SignJwtHandler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::command($type, '{}')));

        // THEN
        self::assertSame('invalid_type', $refusal->reason);
    }

    #[Test]
    public function it_should_write_a_type_made_of_the_whole_alphabet_in_the_header(): void
    {
        // GIVEN
        $handler = new SignJwtHandler();

        // WHEN
        $jwt = $handler(self::command('at+jwt-v1.0_x', '{}'));

        // THEN
        self::assertSame(RfcVectors::b64('{"alg":"HS256","typ":"at+jwt-v1.0_x"}'), explode('.', $jwt)[0]);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function headersByKid(): iterable
    {
        yield 'without kid' => [[], '{"alg":"RS256","typ":"JWT"}'];
        yield 'with a plain kid' => [['kid' => 'k1'], '{"alg":"RS256","typ":"JWT","kid":"k1"}'];
        yield 'with a kid to escape' => [['kid' => 'a/b"é'], '{"alg":"RS256","typ":"JWT","kid":"a\/b\"\u00e9"}'];
    }

    /**
     * @param array<string, string> $kid
     */
    #[Test]
    #[DataProvider('headersByKid')]
    public function it_should_write_the_kid_of_the_key_in_the_header(array $kid, string $expectedHeader): void
    {
        // GIVEN
        $handler = new SignJwtHandler();
        $jwk = RfcVectors::jwkJson('rfc7515-a2', $kid);

        // WHEN
        $jwt = $handler(new SignJwtCommand($jwk, 'RS256', 'JWT', '{}'));

        // THEN
        self::assertSame($expectedHeader, base64_decode(strtr(explode('.', $jwt)[0], '-_', '+/'), true));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedClaims(): iterable
    {
        yield 'array' => ['[]'];
        yield 'not JSON' => ['pas du JSON'];
        yield 'ISO-8859-1' => ["{\"iss\":\"\xe9\"}"];
        yield 'iss number' => ['{"iss":42}'];
        yield 'sub array' => ['{"sub":["a"]}'];
        yield 'aud with a number' => ['{"aud":["a",1]}'];
        yield 'aud object' => ['{"aud":{"0":"b"}}'];
        yield 'exp string' => ['{"exp":"1300819380"}'];
        yield 'nbf boolean' => ['{"nbf":true}'];
        yield 'iat null' => ['{"iat":null}'];
        yield 'jti number' => ['{"jti":7}'];
        yield 'exp out of range' => ['{"exp":1e400}'];
        yield 'iss scheme starting with a digit' => ['{"iss":"1abc:def"}'];
        yield 'sub scheme with a space' => ['{"sub":"a b:c"}'];
        yield 'aud without a scheme' => ['{"aud":["ok",":sans-schema"]}'];
    }

    #[Test]
    #[DataProvider('refusedClaims')]
    public function it_should_refuse_claims_that_are_not_a_json_object_of_well_typed_registered_claims(string $claims): void
    {
        // GIVEN
        $handler = new SignJwtHandler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::command('JWT', $claims)));

        // THEN
        self::assertSame('invalid_claims', $refusal->reason);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function acceptedClaims(): iterable
    {
        yield 'empty object' => ['{}'];
        yield 'URI issuer and audiences' => ['{"iss":"https://as.example","aud":["urn:a","b"]}'];
        yield 'decimal expiration' => ['{"sub":"joe","exp":1300819380.5,"iat":1}'];
        yield 'unknown claim' => ['{"inconnu":{"x":[1,2]}}'];
    }

    #[Test]
    #[DataProvider('acceptedClaims')]
    public function it_should_sign_well_typed_claims(string $claims): void
    {
        // GIVEN
        $handler = new SignJwtHandler();

        // WHEN
        $jwt = $handler(self::command('JWT', $claims));

        // THEN
        self::assertSame(TokenForge::hs256('rfc7515-a1', '{"alg":"HS256","typ":"JWT"}', $claims), $jwt);
    }

    /**
     * @return iterable<string, array{SignJwtCommand, string}>
     */
    public static function firstFailedChecks(): iterable
    {
        $verifyOnly = RfcVectors::jwkJson('rfc7515-a1', ['key_ops' => ['verify']]);

        yield 'verify-only key' => [new SignJwtCommand($verifyOnly, 'HS256', 'JWT', '{}'), 'key_cannot_sign'];
        yield 'verify-only key before the type and the claims' => [new SignJwtCommand($verifyOnly, 'HS256', '', '[]'), 'key_cannot_sign'];
        yield 'public EC key' => [new SignJwtCommand(RfcVectors::jwkJson('rfc7515-a3', remove: ['d']), 'ES256', 'JWT', '{}'), 'key_cannot_sign'];
        yield 'public RSA key' => [new SignJwtCommand(RfcVectors::publicJwkJson('rfc7515-a2'), 'RS256', 'JWT', '{}'), 'key_cannot_sign'];
        yield 'type before the claims' => [self::command('', '[]'), 'invalid_type'];
        yield 'loading refusal' => [new SignJwtCommand(RfcVectors::jwkJson('rfc7515-a1'), null, 'JWT', '{}'), 'algorithm_required'];
    }

    #[Test]
    #[DataProvider('firstFailedChecks')]
    public function it_should_refuse_with_the_reason_of_the_first_failed_check(SignJwtCommand $command, string $expected): void
    {
        // GIVEN
        $handler = new SignJwtHandler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler($command));

        // THEN
        self::assertSame($expected, $refusal->reason);
    }

    #[Test]
    public function it_should_refuse_to_sign_with_a_private_rsa_key_whose_signature_does_not_verify(): void
    {
        // GIVEN
        $handler = new SignJwtHandler();
        $jwk = self::rsaJwkWithWrongD();
        $key = Key::fromJwk($jwk, 'RS256');

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(new SignJwtCommand($jwk, 'RS256', 'JWT', '{}')));

        // THEN
        self::assertSame(Algorithm::RS256, $key->algorithm());
        self::assertTrue($key->canSign());
        self::assertSame('invalid_key', $refusal->reason);
    }

    #[Test]
    public function it_should_sign_with_an_ec_key_jwts_whose_signature_is_64_bytes_and_verifies(): void
    {
        // GIVEN
        $handler = new SignJwtHandler();
        $verifier = new VerifyJwtHandler(new MockClock(), new NullLogger());

        // WHEN
        $jwts = array_map(
            static fn(int $n): string => $handler(new SignJwtCommand(RfcVectors::jwkJson('rfc7515-a3'), 'ES256', 'JWT', \sprintf('{"jti":"%d"}', $n))),
            range(1, 200),
        );

        // THEN
        foreach ($jwts as $n => $jwt) {
            self::assertSame(64, \strlen((string) base64_decode(strtr(explode('.', $jwt)[2], '-_', '+/'), true)));
            $verified = $verifier(new VerifyJwtQuery($jwt, RfcVectors::publicJwkJson('rfc7515-a3'), 'ES256', 'JWT', null, null, false));
            self::assertSame(\sprintf('{"jti":"%d"}', $n + 1), $verified->claimsJson);
        }
    }

    #[Test]
    public function it_should_keep_the_message_of_the_refusal_of_the_domain(): void
    {
        // GIVEN
        $handler = new SignJwtHandler();
        $jwk = RfcVectors::jwkJson('rfc7515-a1');
        $domainRefusal = self::captureRefusal(static fn() => Key::fromJwk($jwk, null));

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(new SignJwtCommand($jwk, null, 'JWT', '{}')));

        // THEN
        self::assertSame($domainRefusal->getMessage(), $refusal->getMessage());
    }

    /**
     * The key of the vector rfc7515-a2 reduced to `n`, `e` and `d`, the last byte of `d` XOR 0x02: OpenSSL loads it
     * and signs with it, but its signature does not verify.
     */
    private static function rsaJwkWithWrongD(): string
    {
        $d = RfcVectors::bytes('rfc7515-a2', 'd');
        $wrongD = substr($d, 0, -1) . \chr(\ord(substr($d, -1)) ^ 0x02);

        return RfcVectors::jwkJson('rfc7515-a2', ['d' => RfcVectors::b64($wrongD)], ['p', 'q', 'dp', 'dq', 'qi']);
    }

    private static function command(string $type, string $claims): SignJwtCommand
    {
        return new SignJwtCommand(RfcVectors::jwkJson('rfc7515-a1'), 'HS256', $type, $claims);
    }
}
