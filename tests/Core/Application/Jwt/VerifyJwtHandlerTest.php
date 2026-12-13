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
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query(self::signedWithHeader($header))));

        // THEN
        self::assertSame('malformed_token', $refusal->reason);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function headersWithoutAStringAlgOrWithANonStringKid(): iterable
    {
        yield 'no alg' => ['{"typ":"JWT"}'];
        yield 'alg that is a number' => ['{"alg":256,"typ":"JWT"}'];
        yield 'kid that is a number' => ['{"alg":"HS256","typ":"JWT","kid":7}'];
    }

    #[Test]
    #[DataProvider('headersWithoutAStringAlgOrWithANonStringKid')]
    public function it_should_refuse_a_token_whose_header_has_no_string_alg_or_a_kid_that_is_not_a_string(string $header): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query(self::signedWithHeader($header))));

        // THEN
        self::assertSame('malformed_token', $refusal->reason);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function headersWithACriticalParameter(): iterable
    {
        yield 'crit exp' => ['{"alg":"HS256","typ":"JWT","crit":["exp"],"exp":1363284000}'];
        yield 'crit b64' => ['{"alg":"HS256","typ":"JWT","crit":["b64"],"b64":false}'];
        yield 'crit jku' => ['{"alg":"HS256","typ":"JWT","crit":["jku"],"jku":"https://a.example"}'];
        yield 'empty crit' => ['{"alg":"HS256","typ":"JWT","crit":[]}'];
        yield 'crit that is a string' => ['{"alg":"HS256","typ":"JWT","crit":"exp"}'];
        yield 'crit that is null' => ['{"alg":"HS256","typ":"JWT","crit":null}'];
    }

    #[Test]
    #[DataProvider('headersWithACriticalParameter')]
    public function it_should_refuse_a_token_whose_header_carries_crit_whatever_its_value(string $header): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query(self::signedWithHeader($header))));

        // THEN
        self::assertSame('unsupported_critical_parameter', $refusal->reason);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function headersWithTheAlgorithmOfTheKey(): iterable
    {
        yield 'alg HS256' => [self::HEADER];
        yield 'exp without crit' => ['{"alg":"HS256","typ":"JWT","exp":1363284000}'];
        yield 'ignored parameters' => [
            '{"alg":"HS256","typ":"JWT","kid":"k1","cty":"JWT",' . self::keyParameters() . ',"foo":{"bar":[1]}}',
        ];
        yield 'duplicate alg whose last value is HS256' => ['{"alg":"none","alg":"HS256","typ":"JWT"}'];
    }

    #[Test]
    #[DataProvider('headersWithTheAlgorithmOfTheKey')]
    public function it_should_accept_a_token_whose_header_has_the_algorithm_of_the_key_and_no_crit(string $header): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $jwt = $handler(self::query(self::signedWithHeader($header)));

        // THEN
        self::assertSame($header, $jwt->headerJson);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function tokensWithAnotherAlgorithm(): iterable
    {
        yield 'alg hs256' => [self::signedWithHeader('{"alg":"hs256","typ":"JWT"}')];
        yield 'alg HS512' => [self::signedWithHeader('{"alg":"HS512","typ":"JWT"}')];
        yield 'alg RS256' => [self::signedWithHeader('{"alg":"RS256","typ":"JWT"}')];
        yield 'alg NONE' => [self::signedWithHeader('{"alg":"NONE","typ":"JWT"}')];
        yield 'alg none with an empty signature' => [
            TokenForge::fromParts(RfcVectors::b64('{"alg":"none","typ":"JWT"}'), RfcVectors::b64('{"iss":"joe"}'), ''),
        ];
        yield 'duplicate alg whose last value is none' => [self::signedWithHeader('{"alg":"HS256","alg":"none","typ":"JWT"}')];
    }

    #[Test]
    #[DataProvider('tokensWithAnotherAlgorithm')]
    public function it_should_refuse_a_token_whose_alg_is_not_the_algorithm_of_the_key(string $token): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query($token)));

        // THEN
        self::assertSame('algorithm_mismatch', $refusal->reason);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function headersFailingSeveralChecks(): iterable
    {
        yield 'alg that is a number, and crit' => ['{"alg":7,"crit":["x"]}', 'malformed_token'];
        yield 'crit, and alg of another key' => ['{"alg":"RS256","crit":["x"]}', 'unsupported_critical_parameter'];
    }

    #[Test]
    #[DataProvider('headersFailingSeveralChecks')]
    public function it_should_give_the_reason_of_the_first_header_check_that_fails(string $header, string $expected): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query(self::signedWithHeader($header))));

        // THEN
        self::assertSame($expected, $refusal->reason);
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
        yield 'key carried by the header' => [
            TokenForge::hs256('rfc7520-44', '{"alg":"HS256","typ":"JWT",' . self::keyParameters() . '}', '{}'),
            self::keyHs(),
        ];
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

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function expectedTypes(): iterable
    {
        yield 'same type' => [self::HEADER, 'JWT'];
        yield 'other case' => ['{"alg":"HS256","typ":"jwt"}', 'JWT'];
        yield 'application prefix in the token' => ['{"alg":"HS256","typ":"application/jwt"}', 'JWT'];
        yield 'application prefix and other case in the expectation' => ['{"alg":"HS256","typ":"at+jwt"}', 'application/AT+JWT'];
    }

    #[Test]
    #[DataProvider('expectedTypes')]
    public function it_should_accept_a_jwt_whose_type_is_the_expected_type(string $header, string $type): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $jwt = $handler(self::query(self::signedWithHeader($header), type: $type));

        // THEN
        self::assertSame($header, $jwt->headerJson);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function headersWithoutTheExpectedType(): iterable
    {
        yield 'other type' => ['{"alg":"HS256","typ":"at+jwt"}'];
        yield 'other media type' => ['{"alg":"HS256","typ":"text/jwt"}'];
        yield 'no typ' => ['{"alg":"HS256"}'];
        yield 'typ that is a number' => ['{"alg":"HS256","typ":1}'];
        yield 'empty typ' => ['{"alg":"HS256","typ":""}'];
    }

    #[Test]
    #[DataProvider('headersWithoutTheExpectedType')]
    public function it_should_refuse_a_jwt_whose_type_is_not_the_expected_type(string $header): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query(self::signedWithHeader($header))));

        // THEN
        self::assertSame('unexpected_type', $refusal->reason);
    }

    #[Test]
    public function it_should_check_the_type_before_the_claims(): void
    {
        // GIVEN
        $handler = self::handler();
        $token = TokenForge::hs256('rfc7515-a1', '{"alg":"HS256","typ":"at+jwt"}', '[]');

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query($token)));

        // THEN
        self::assertSame('unexpected_type', $refusal->reason);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function claimsWithARegisteredClaimOfAnotherType(): iterable
    {
        yield 'iss number' => ['{"iss":1}'];
        yield 'sub object' => ['{"sub":{}}'];
        yield 'aud with a number' => ['{"aud":[1]}'];
        yield 'aud object' => ['{"aud":{"a":"b"}}'];
        yield 'aud object with a numeric name' => ['{"aud":{"0":"b"}}'];
        yield 'exp string' => ['{"exp":"1300819380"}'];
        yield 'nbf boolean' => ['{"nbf":false}'];
        yield 'iat string' => ['{"iat":"hier"}'];
        yield 'jti number' => ['{"jti":1}'];
        yield 'exp out of range' => ['{"exp":1e400}'];
        yield 'nbf out of range' => ['{"nbf":-1e400}'];
    }

    #[Test]
    #[DataProvider('claimsWithARegisteredClaimOfAnotherType')]
    public function it_should_refuse_a_jwt_whose_registered_claim_has_another_json_type(string $claims): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query(TokenForge::hs256('rfc7515-a1', self::HEADER, $claims))));

        // THEN
        self::assertSame('malformed_claims', $refusal->reason);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wellTypedClaims(): iterable
    {
        yield 'unknown claim' => ['{"inconnu":[1,{"a":null}]}'];
        yield 'decimal iat and string jti' => ['{"iat":1300819380.5,"jti":"x"}'];
    }

    #[Test]
    #[DataProvider('wellTypedClaims')]
    public function it_should_accept_a_jwt_whose_registered_claims_have_their_json_type(string $claims): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $jwt = $handler(self::query(TokenForge::hs256('rfc7515-a1', self::HEADER, $claims)));

        // THEN
        self::assertSame($claims, $jwt->claimsJson);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function claimsWithTheExpectedIssuer(): iterable
    {
        yield 'same issuer' => ['{"iss":"https://as.example"}', 'https://as.example'];
        yield 'issuer outside the basic multilingual plane' => ["{\"iss\":\"\u{1F600}\"}", "\u{1F600}"];
        yield 'any issuer with the issuer waiver' => ['{"iss":"n\'importe qui"}', null];
        yield 'no iss with the issuer waiver' => ['{}', null];
        yield 'duplicate iss whose last value is the issuer' => ['{"iss":"eve","iss":"joe"}', 'joe'];
    }

    #[Test]
    #[DataProvider('claimsWithTheExpectedIssuer')]
    public function it_should_accept_a_jwt_whose_issuer_is_the_expected_issuer_or_waived(string $claims, ?string $issuer): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $jwt = $handler(self::query(self::signedWithClaims($claims), issuer: $issuer));

        // THEN
        self::assertSame($claims, $jwt->claimsJson);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function claimsWithoutTheExpectedIssuer(): iterable
    {
        yield 'trailing slash' => ['{"iss":"https://as.example/"}', 'https://as.example'];
        yield 'other case' => ['{"iss":"https://AS.example"}', 'https://as.example'];
        yield 'no iss' => ['{}', 'https://as.example'];
        yield 'NFD form of the NFC issuer' => ["{\"iss\":\"e\u{0301}\"}", "\u{00e9}"];
        yield 'other writing of the same number' => ['{"iss":"1e3"}', '1000'];
    }

    #[Test]
    #[DataProvider('claimsWithoutTheExpectedIssuer')]
    public function it_should_refuse_a_jwt_whose_issuer_is_not_the_expected_issuer(string $claims, string $issuer): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query(self::signedWithClaims($claims), issuer: $issuer)));

        // THEN
        self::assertSame('issuer_mismatch', $refusal->reason);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function claimsWithTheExpectedAudience(): iterable
    {
        yield 'same audience' => ['{"aud":"api"}', 'api'];
        yield 'array that contains the audience' => ['{"aud":["autre","api"]}', 'api'];
        yield 'no aud with the audience waiver' => ['{}', null];
    }

    #[Test]
    #[DataProvider('claimsWithTheExpectedAudience')]
    public function it_should_accept_a_jwt_whose_audience_is_the_expected_audience_or_absent_with_the_waiver(string $claims, ?string $audience): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $jwt = $handler(self::query(self::signedWithClaims($claims), audience: $audience));

        // THEN
        self::assertSame($claims, $jwt->claimsJson);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function claimsWithoutTheExpectedAudience(): iterable
    {
        yield 'other case' => ['{"aud":"API"}', 'api'];
        yield 'array without the audience' => ['{"aud":["autre"]}', 'api'];
        yield 'empty array' => ['{"aud":[]}', 'api'];
        yield 'no aud' => ['{}', 'api'];
        yield 'other writing of the same number' => ['{"aud":"1e3"}', '1000'];
        yield 'array with another writing of the same number' => ['{"aud":["1e3"]}', '1000'];
        yield 'aud with the audience waiver' => ['{"aud":"api"}', null];
        yield 'empty array with the audience waiver' => ['{"aud":[]}', null];
    }

    #[Test]
    #[DataProvider('claimsWithoutTheExpectedAudience')]
    public function it_should_refuse_a_jwt_whose_audience_is_not_the_expected_audience_or_present_with_the_waiver(string $claims, ?string $audience): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query(self::signedWithClaims($claims), audience: $audience)));

        // THEN
        self::assertSame('audience_mismatch', $refusal->reason);
    }

    #[Test]
    public function it_should_check_the_issuer_before_the_audience(): void
    {
        // GIVEN
        $handler = self::handler();
        $token = self::signedWithClaims('{"iss":"eve","aud":"autre"}');

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query($token, issuer: 'joe', audience: 'api')));

        // THEN
        self::assertSame('issuer_mismatch', $refusal->reason);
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

    private static function query(string $token, ?string $jwk = null, string $type = 'JWT', ?string $issuer = null, ?string $audience = null): VerifyJwtQuery
    {
        return new VerifyJwtQuery($token, $jwk ?? self::keyHs(), 'HS256', $type, $issuer, $audience, false);
    }

    private static function signedWithClaims(string $claims): string
    {
        return TokenForge::hs256('rfc7515-a1', self::HEADER, $claims);
    }

    private static function signedWithHeader(string $header): string
    {
        return TokenForge::hs256('rfc7515-a1', $header, '{}');
    }

    /**
     * The header parameters that could name a key: the verification never reads them.
     */
    private static function keyParameters(): string
    {
        return '"jwk":' . RfcVectors::jwkJson('rfc7520-44')
            . ',"jku":"https://attacker.example/keys","x5u":"https://attacker.example/cert","x5c":["AA"],"x5t":"AA"';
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
