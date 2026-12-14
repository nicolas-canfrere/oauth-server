<?php

declare(strict_types=1);

namespace App\Tests\Core\Application\Jwt;

use App\Core\Application\Jwt\VerifyJwtWithKeySetHandler;
use App\Core\Application\Jwt\VerifyJwtWithKeySetQuery;
use App\Tests\Support\Jwt\RefusalCaptureTrait;
use App\Tests\Support\Jwt\RfcVectors;
use App\Tests\Support\Jwt\TokenForge;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class VerifyJwtWithKeySetHandlerTest extends TestCase
{
    use RefusalCaptureTrait;

    private const int NOW = 1800000000;

    // An hour before the expiration: outside the default leeway.
    private const string CLAIMS = '{"iss":"https://as.example","exp":1800003600}';

    private const string EXPIRED_CLAIMS = '{"iss":"https://as.example","exp":1799996400}';

    private const array PRIVATE_MEMBERS = ['d', 'p', 'q', 'dp', 'dq', 'qi'];

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedKeySets(): iterable
    {
        yield 'empty text' => [''];
        yield 'truncated JSON' => ['{"keys":['];
        yield 'array' => ['[{"kty":"RSA"}]'];
        yield 'no keys member' => ['{}'];
        yield 'keys member with another case' => ['{"Keys":[]}'];
        yield 'keys that is an object' => ['{"keys":{"0":{}}}'];
        yield 'keys that is a string' => ['{"keys":"[]"}'];
        yield 'keys that is null' => ['{"keys":null}'];
        yield 'ISO-8859-1 text with an accented character' => ["{\"keys\":[],\"name\":\"cl\xe9\"}"];
        yield 'member name that starts with U+0000' => ['{"\u0000a":1,"keys":[]}'];
    }

    #[Test]
    #[DataProvider('malformedKeySets')]
    public function it_should_refuse_a_malformed_jwk_set(string $jwkSet): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query(self::rsToken('a'), $jwkSet)));

        // THEN
        self::assertSame('malformed_key_set', $refusal->reason);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function keySetsWithAKeptKey(): iterable
    {
        $a = self::rsPublicJwk(['use' => 'sig', 'alg' => 'RS256', 'kid' => 'a']);

        yield 'other members' => ['{"keys":[' . $a . '],"next":"x","count":1}'];
        yield 'keys written twice' => ['{"keys":"x","keys":[' . $a . ']}'];
        yield 'key of an unknown type' => ['{"keys":[{"kty":"OKP","crv":"Ed25519","x":"AA","kid":"a2"},' . $a . ']}'];
        yield 'key without a required member' => ['{"keys":[{"kty":"RSA","alg":"RS256","kid":"a3","e":"AQAB"},' . $a . ']}'];
        yield 'key on an unsupported curve' => ['{"keys":[{"kty":"EC","alg":"ES256","crv":"P-384","x":"AA","y":"AA"},' . $a . ']}'];
        yield 'elements that are not JSON objects' => ['{"keys":["a",7,null,[' . $a . '],' . $a . ']}'];
        yield 'unknown member with a number beyond the range of a float' => ['{"keys":[' . substr($a, 0, -1) . ',"size":1e999}]}'];
    }

    #[Test]
    #[DataProvider('keySetsWithAKeptKey')]
    public function it_should_ignore_what_a_jwk_set_carries_besides_its_usable_keys(string $jwkSet): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $jwt = $handler(self::query(self::rsToken('a'), $jwkSet));

        // THEN
        self::assertSame(self::CLAIMS, $jwt->claimsJson);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function keysThatAreNotKept(): iterable
    {
        yield 'oct key' => [
            TokenForge::hs256('rfc7515-a1', '{"alg":"HS256","typ":"JWT","kid":"a"}', self::CLAIMS),
            RfcVectors::jwkJson('rfc7515-a1', ['alg' => 'HS256', 'kid' => 'a']),
        ];
        yield 'key without alg' => [self::rsToken('a'), self::rsPublicJwk(['kid' => 'a'])];
        yield 'key for encryption' => [self::rsToken('a'), self::rsPublicJwk(['use' => 'enc', 'alg' => 'RS256', 'kid' => 'a'])];
        yield 'RSA key of 1024 bits' => [self::rsToken('a'), self::weakRsaPublicJwk()];
    }

    #[Test]
    #[DataProvider('keysThatAreNotKept')]
    public function it_should_not_verify_with_a_key_that_the_jwk_set_does_not_keep(string $token, string $key): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query($token, self::keySet($key))));

        // THEN
        self::assertSame('unknown_key_id', $refusal->reason);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function tokensOfEitherKey(): iterable
    {
        yield 'RS256 token of the RSA key' => [self::rsToken('r')];
        yield 'ES256 token of the EC key' => [self::esToken('e')];
    }

    #[Test]
    #[DataProvider('tokensOfEitherKey')]
    public function it_should_verify_with_the_key_that_the_kid_designates(string $token): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $jwt = $handler(self::query($token, self::rsaAndEcKeySet()));

        // THEN
        self::assertSame(self::CLAIMS, $jwt->claimsJson);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function tokensWhoseKeyCannotBeDetermined(): iterable
    {
        $key1 = self::rsPublicJwk(['use' => 'sig', 'alg' => 'RS256', 'kid' => 'Key-1']);
        $withoutKid = self::rsPublicJwk(['use' => 'sig', 'alg' => 'RS256']);
        $withoutKidInTheHeader = self::rsSigned('{"alg":"RS256","typ":"JWT"}');

        yield 'no kid' => [self::keySet($key1), $withoutKidInTheHeader, 'missing_key_id'];
        yield 'no kid, and a key without kid' => [self::keySet($withoutKid), $withoutKidInTheHeader, 'missing_key_id'];
        yield 'kid with another case' => [self::keySet($key1), self::rsToken('key-1'), 'unknown_key_id'];
        yield 'kid with a trailing space' => [self::keySet($key1), self::rsToken('Key-1 '), 'unknown_key_id'];
        yield 'empty kid' => [self::keySet($key1), self::rsToken(''), 'unknown_key_id'];
        yield 'kid that is a path' => [self::keySet($key1), self::rsToken('../../etc/passwd'), 'unknown_key_id'];
        yield 'kid, and a key without kid' => [self::keySet($withoutKid), self::rsToken('Key-1'), 'unknown_key_id'];
        yield 'kid, and no key' => ['{"keys":[]}', self::rsToken('Key-1'), 'unknown_key_id'];
        yield 'kid of an RSA key and of an EC key' => [
            self::keySet($key1, self::esPublicJwk(['use' => 'sig', 'alg' => 'ES256', 'kid' => 'Key-1'])),
            self::rsToken('Key-1'),
            'ambiguous_key_id',
        ];
        yield 'kid of the same key twice' => [self::keySet($key1, $key1), self::rsToken('Key-1'), 'ambiguous_key_id'];
    }

    #[Test]
    #[DataProvider('tokensWhoseKeyCannotBeDetermined')]
    public function it_should_refuse_a_token_whose_key_cannot_be_determined(string $jwkSet, string $token, string $expected): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query($token, $jwkSet)));

        // THEN
        self::assertSame($expected, $refusal->reason);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function tokensWhoseAlgIsNotTheOneOfTheDesignatedKey(): iterable
    {
        $hs256Header = '{"alg":"HS256","typ":"JWT","kid":"r"}';

        yield 'alg none' => [self::unsigned('{"alg":"none","typ":"JWT","kid":"r"}')];
        yield 'HS256 with the public form of the RSA key as secret' => [
            TokenForge::hs256WithSecret(self::rsPublicJwk(['use' => 'sig', 'alg' => 'RS256', 'kid' => 'r']), $hs256Header, self::CLAIMS),
        ];
        yield 'HS256 with the PEM of the RSA key as secret' => [
            TokenForge::hs256WithSecret(RfcVectors::rsaPublicPem('rfc7515-a2'), $hs256Header, self::CLAIMS),
        ];
        yield 'RS256 token with the kid of the EC key' => [self::rsToken('e')];
        yield 'ES256 token with the kid of the RSA key' => [self::esToken('r')];
    }

    #[Test]
    #[DataProvider('tokensWhoseAlgIsNotTheOneOfTheDesignatedKey')]
    public function it_should_refuse_a_token_whose_alg_is_not_the_algorithm_of_the_designated_key(string $token): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query($token, self::rsaAndEcKeySet())));

        // THEN
        self::assertSame('algorithm_mismatch', $refusal->reason);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function tokensFailingAtEachCheck(): iterable
    {
        $r = self::keySet(self::rsPublicJwk(['use' => 'sig', 'alg' => 'RS256', 'kid' => 'r']));
        $signOnly = self::keySet(self::rsPublicJwk(['alg' => 'RS256', 'kid' => 'r', 'key_ops' => ['sign']]));
        [$header, $claims, $signature] = explode('.', self::rsSigned('{"alg":"RS256","kid":"r"}'));
        $alteredSignature = ($signature[0] === 'A' ? 'B' : 'A') . substr($signature, 1);

        yield 'malformed key set' => ['{"keys":7}', 'a.b', '', 'malformed_key_set'];
        yield 'invalid expectations' => [$r, 'a.b', '', 'invalid_expectations'];
        yield 'kid that is not a string, and crit' => [$r, self::rsSigned('{"alg":"RS256","kid":7,"crit":["x"]}'), 'JWT', 'malformed_token'];
        yield 'crit, and no kid' => [$r, self::rsSigned('{"alg":"RS256","crit":["x"]}'), 'JWT', 'unsupported_critical_parameter'];
        yield 'no kid, and alg none' => [$r, self::unsigned('{"alg":"none","typ":"JWT"}'), 'JWT', 'missing_key_id'];
        yield 'unknown kid, and alg none' => [$r, self::unsigned('{"alg":"none","typ":"JWT","kid":"z"}'), 'JWT', 'unknown_key_id'];
        yield 'sign-only key, and alg none' => [$signOnly, self::unsigned('{"alg":"none","typ":"JWT","kid":"r"}'), 'JWT', 'key_cannot_verify'];
        yield 'altered signature, and no typ' => [$r, TokenForge::fromParts($header, $claims, $alteredSignature), 'JWT', 'invalid_signature'];
        yield 'expired' => [$r, self::rsSigned('{"alg":"RS256","typ":"JWT","kid":"r"}', self::EXPIRED_CLAIMS), 'JWT', 'expired'];
    }

    #[Test]
    #[DataProvider('tokensFailingAtEachCheck')]
    public function it_should_refuse_with_the_reason_of_the_first_failed_check(string $jwkSet, string $token, string $type, string $expected): void
    {
        // GIVEN
        $handler = self::handler();

        // WHEN
        $refusal = self::captureJwtRefusal(static fn() => $handler(self::query($token, $jwkSet, $type)));

        // THEN
        self::assertSame($expected, $refusal->reason);
    }

    #[Test]
    public function it_should_log_the_reason_of_a_refusal(): void
    {
        // GIVEN
        $logs = new TestHandler();
        $handler = self::handler($logs);

        // WHEN
        self::captureJwtRefusal(static fn() => $handler(self::query(self::rsToken('z'), self::rsaAndEcKeySet())));

        // THEN
        $records = $logs->getRecords();
        self::assertCount(1, $records);
        self::assertSame(Level::Info, $records[0]->level);
        self::assertSame(['reason' => 'unknown_key_id'], $records[0]->context);
    }

    #[Test]
    public function it_should_not_log_an_accepted_jwt(): void
    {
        // GIVEN
        $logs = new TestHandler();
        $handler = self::handler($logs);

        // WHEN
        $handler(self::query(self::rsToken('r'), self::rsaAndEcKeySet()));

        // THEN
        self::assertSame([], $logs->getRecords());
    }

    #[Test]
    public function it_should_default_to_an_expiration_requirement_and_a_30_second_leeway(): void
    {
        // WHEN
        $query = new VerifyJwtWithKeySetQuery(self::rsToken('r'), self::rsaAndEcKeySet(), 'JWT', null, null);

        // THEN
        self::assertTrue($query->expirationRequired);
        self::assertSame(30, $query->leeway);
    }

    private static function handler(TestHandler $logs = new TestHandler()): VerifyJwtWithKeySetHandler
    {
        return new VerifyJwtWithKeySetHandler(new MockClock(new \DateTimeImmutable('@' . self::NOW)), new Logger('app', [$logs]));
    }

    /**
     * Type `JWT` by default, issuer and audience waived, and the default expiration requirement and leeway.
     */
    private static function query(string $token, string $jwkSet, string $type = 'JWT'): VerifyJwtWithKeySetQuery
    {
        return new VerifyJwtWithKeySetQuery($token, $jwkSet, $type, null, null);
    }

    private static function keySet(string ...$keys): string
    {
        return '{"keys":[' . implode(',', $keys) . ']}';
    }

    /**
     * The public RSA key with `"kid":"r"` and the public EC key with `"kid":"e"`.
     */
    private static function rsaAndEcKeySet(): string
    {
        return self::keySet(
            self::rsPublicJwk(['use' => 'sig', 'alg' => 'RS256', 'kid' => 'r']),
            self::esPublicJwk(['use' => 'sig', 'alg' => 'ES256', 'kid' => 'e']),
        );
    }

    /**
     * The public key of the RSA vector rfc7515-a2, with the members of `$set`.
     *
     * @param array<string, mixed> $set
     */
    private static function rsPublicJwk(array $set): string
    {
        return RfcVectors::jwkJson('rfc7515-a2', $set, self::PRIVATE_MEMBERS);
    }

    /**
     * The public key of the EC vector rfc7515-a3, with the members of `$set`.
     *
     * @param array<string, mixed> $set
     */
    private static function esPublicJwk(array $set): string
    {
        return RfcVectors::jwkJson('rfc7515-a3', $set, self::PRIVATE_MEMBERS);
    }

    /**
     * A public RSA key of 1024 bits, drawn for the test, with `"alg":"RS256"` and `"kid":"a"`.
     */
    private static function weakRsaPublicJwk(): string
    {
        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 1024]) ?: throw new \UnexpectedValueException('OpenSSL draws no RSA key.');
        $rsa = openssl_pkey_get_details($key)['rsa'] ?? null;
        $n = \is_array($rsa) ? $rsa['n'] ?? null : null;
        $e = \is_array($rsa) ? $rsa['e'] ?? null : null;
        if (!\is_string($n) || !\is_string($e)) {
            throw new \UnexpectedValueException('OpenSSL gives no RSA members.');
        }

        return json_encode(['kty' => 'RSA', 'alg' => 'RS256', 'kid' => 'a', 'n' => RfcVectors::b64($n), 'e' => RfcVectors::b64($e)], \JSON_THROW_ON_ERROR);
    }

    /**
     * An RS256 token of the RSA vector rfc7515-a2, of type `JWT`, with this `kid`.
     */
    private static function rsToken(string $kid): string
    {
        return self::rsSigned('{"alg":"RS256","typ":"JWT","kid":' . json_encode($kid, \JSON_THROW_ON_ERROR) . '}');
    }

    /**
     * An ES256 token of the EC vector rfc7515-a3, of type `JWT`, with this `kid`.
     */
    private static function esToken(string $kid): string
    {
        return TokenForge::es256('rfc7515-a3', '{"alg":"ES256","typ":"JWT","kid":' . json_encode($kid, \JSON_THROW_ON_ERROR) . '}', self::CLAIMS);
    }

    private static function rsSigned(string $header, string $claims = self::CLAIMS): string
    {
        return TokenForge::rsa('rfc7515-a2', $header, $claims, \OPENSSL_ALGO_SHA256);
    }

    /**
     * A token with this header and an empty signature.
     */
    private static function unsigned(string $header): string
    {
        return TokenForge::fromParts(RfcVectors::b64($header), RfcVectors::b64(self::CLAIMS), '');
    }
}
