<?php

declare(strict_types=1);

namespace App\Tests\Core\Application\Jwt;

use App\Core\Application\Jwt\VerifyJwtHandler;
use App\Core\Application\Jwt\VerifyJwtQuery;
use App\Tests\Support\Jwt\RefusalCaptureTrait;
use App\Tests\Support\Jwt\RfcVectors;
use App\Tests\Support\Jwt\TokenForge;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class VerifyJwtHandlerTest extends TestCase
{
    use RefusalCaptureTrait;

    // Before the `exp` of the token of the vector rfc7515-a1 (1300819380).
    private const int NOW = 1300000000;

    private const string HEADER = '{"alg":"HS256","typ":"JWT"}';

    #[Test]
    public function it_should_return_the_decoded_header_and_claims_of_a_verified_jwt(): void
    {
        // GIVEN
        $handler = self::handler();
        [$headerPart, $claimsPart] = explode('.', RfcVectors::token('rfc7515-a1'));

        // WHEN
        $jwt = $handler(self::query(RfcVectors::token('rfc7515-a1')));

        // THEN
        self::assertSame(self::decode($headerPart), $jwt->headerJson);
        self::assertSame(self::decode($claimsPart), $jwt->claimsJson);
        self::assertSame('HS256', $jwt->header['alg']);
        self::assertSame('joe', $jwt->claims['iss']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badlyCutOrEncodedTokens(): iterable
    {
        $token = RfcVectors::token('rfc7515-a1');
        [$header, $claims, $signature] = explode('.', $token);

        yield 'third part and its dot removed' => [$header . '.' . $claims];
        yield 'fourth part added' => [$token . '.AA'];
        yield 'empty token' => [''];
        yield 'trailing space' => [$token . ' '];
        yield 'line feed in the second part' => [TokenForge::fromParts($header, substr($claims, 0, 10) . "\n" . substr($claims, 10), $signature)];
        yield 'padding after the first part' => [TokenForge::fromParts($header . '=', $claims, $signature)];
        yield 'standard alphabet in the third part' => [TokenForge::fromParts($header, $claims, str_replace('-', '+', $signature))];
        yield 'other writing of the same signature bytes' => [TokenForge::fromParts($header, $claims, substr($signature, 0, -1) . 'l')];
    }

    #[Test]
    #[DataProvider('badlyCutOrEncodedTokens')]
    public function it_should_refuse_a_token_that_is_not_three_parts_of_strict_base64url(string $token): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query($token)));

        // THEN
        self::assertSame('malformed_token', $refusal->reason);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function headersThatAreNotJsonObjects(): iterable
    {
        yield 'array' => ['[]'];
        yield 'string' => ['"HS256"'];
        yield 'missing closing brace' => ['{"alg":"HS256","typ":"JWT"'];
        yield 'trailing text' => ['{"alg":"HS256","typ":"JWT"}x'];
        yield 'not UTF-8' => ["{\"alg\":\"HS256\",\"typ\":\"JWT\",\"x\":\"\xff\"}"];
        yield 'empty' => [''];
    }

    #[Test]
    #[DataProvider('headersThatAreNotJsonObjects')]
    public function it_should_refuse_a_token_whose_header_is_not_a_json_object_in_utf8(string $header): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query(TokenForge::hs256('rfc7515-a1', $header, '{}'))));

        // THEN
        self::assertSame('malformed_token', $refusal->reason);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badSignatures(): iterable
    {
        $token = RfcVectors::token('rfc7515-a1');
        [$header, $claims, $signature] = explode('.', $token);
        $signatureBytes = (string) base64_decode(strtr($signature, '-_', '+/'), true);

        yield 'claims replaced' => [TokenForge::fromParts($header, RfcVectors::b64('{"iss":"eve"}'), $signature), self::keyHs()];
        yield 'other key' => [$token, RfcVectors::jwkJson('rfc7520-44')];
        yield 'empty signature' => [TokenForge::fromParts($header, $claims, ''), self::keyHs()];
        yield 'signature cut to 31 bytes' => [TokenForge::fromParts($header, $claims, RfcVectors::b64(substr($signatureBytes, 0, 31))), self::keyHs()];
    }

    #[Test]
    #[DataProvider('badSignatures')]
    public function it_should_refuse_a_token_whose_signature_does_not_match(string $token, string $jwk): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query($token, $jwk)));

        // THEN
        self::assertSame('invalid_signature', $refusal->reason);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function claimsThatAreNotJsonObjects(): iterable
    {
        yield 'empty' => [''];
        yield 'array' => ['[]'];
        yield 'text' => ["It's a dangerous business"];
        yield 'not UTF-8' => ["{\"iss\":\"\xff\"}"];
    }

    #[Test]
    #[DataProvider('claimsThatAreNotJsonObjects')]
    public function it_should_refuse_a_jwt_whose_claims_are_not_a_json_object_in_utf8(string $claims): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query(TokenForge::hs256('rfc7515-a1', self::HEADER, $claims))));

        // THEN
        self::assertSame('malformed_claims', $refusal->reason);
    }

    #[Test]
    public function it_should_refuse_to_verify_with_a_key_whose_operations_exclude_verify(): void
    {
        // GIVEN
        $handler = self::handler();
        $signOnly = RfcVectors::jwkJson('rfc7515-a1', ['key_ops' => ['sign']]);

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query(RfcVectors::token('rfc7515-a1'), $signOnly)));

        // THEN
        self::assertSame('key_cannot_verify', $refusal->reason);
    }

    /**
     * @return iterable<string, array{VerifyJwtQuery}>
     */
    public static function invalidExpectations(): iterable
    {
        $token = RfcVectors::token('rfc7515-a1');

        yield 'empty type' => [new VerifyJwtQuery($token, self::keyHs(), 'HS256', '', null, null, false)];
        yield 'leeway -1' => [new VerifyJwtQuery($token, self::keyHs(), 'HS256', 'JWT', null, null, false, -1)];
        yield 'leeway 301' => [new VerifyJwtQuery($token, self::keyHs(), 'HS256', 'JWT', null, null, false, 301)];
        yield 'empty issuer' => [new VerifyJwtQuery($token, self::keyHs(), 'HS256', 'JWT', '', null, false)];
        yield 'empty audience' => [new VerifyJwtQuery($token, self::keyHs(), 'HS256', 'JWT', null, '', false)];
    }

    #[Test]
    #[DataProvider('invalidExpectations')]
    public function it_should_refuse_invalid_expectations(VerifyJwtQuery $query): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler($query));

        // THEN
        self::assertSame('invalid_expectations', $refusal->reason);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function leewayBounds(): iterable
    {
        yield 'leeway 0' => [0];
        yield 'leeway 300' => [300];
    }

    #[Test]
    #[DataProvider('leewayBounds')]
    public function it_should_accept_a_leeway_at_the_bounds_of_its_range(int $leeway): void
    {
        // GIVEN
        $handler = self::handler();
        $token = RfcVectors::token('rfc7515-a1');

        // WHEN
        $jwt = $handler(new VerifyJwtQuery($token, self::keyHs(), 'HS256', 'JWT', null, null, false, $leeway));

        // THEN
        self::assertSame('joe', $jwt->claims['iss']);
    }

    #[Test]
    public function it_should_require_the_expiration_and_allow_a_30_second_leeway_unless_the_query_says_otherwise(): void
    {
        // WHEN
        $query = new VerifyJwtQuery(RfcVectors::token('rfc7515-a1'), self::keyHs(), 'HS256', 'JWT', null, null);

        // THEN
        self::assertTrue($query->expirationRequired);
        self::assertSame(30, $query->leeway);
    }

    /**
     * @return iterable<string, array{VerifyJwtQuery, string}>
     */
    public static function keyAndExpectationsBeforeTheToken(): iterable
    {
        $token = 'pas.un.jeton!';

        yield 'empty type' => [new VerifyJwtQuery($token, self::keyHs(), 'HS256', '', null, null, false), 'invalid_expectations'];
        yield 'sign-only key' => [
            new VerifyJwtQuery($token, RfcVectors::jwkJson('rfc7515-a1', ['key_ops' => ['sign']]), 'HS256', 'JWT', null, null, false),
            'key_cannot_verify',
        ];
        yield 'oct key loaded with RS256' => [new VerifyJwtQuery($token, self::keyHs(), 'RS256', '', null, null, false), 'key_algorithm_mismatch'];
    }

    #[Test]
    #[DataProvider('keyAndExpectationsBeforeTheToken')]
    public function it_should_check_the_key_and_the_expectations_before_the_token(VerifyJwtQuery $query, string $expected): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler($query));

        // THEN
        self::assertSame($expected, $refusal->reason);
    }

    private static function handler(int $now = self::NOW): VerifyJwtHandler
    {
        return new VerifyJwtHandler(new MockClock(new \DateTimeImmutable('@' . $now)));
    }

    private static function query(string $token, ?string $jwk = null): VerifyJwtQuery
    {
        return new VerifyJwtQuery($token, $jwk ?? self::keyHs(), 'HS256', 'JWT', null, null, false);
    }

    private static function keyHs(): string
    {
        return RfcVectors::jwkJson('rfc7515-a1');
    }

    private static function decode(string $part): string
    {
        return (string) base64_decode(strtr($part, '-_', '+/'), true);
    }
}
