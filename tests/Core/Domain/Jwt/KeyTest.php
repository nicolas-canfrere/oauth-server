<?php

declare(strict_types=1);

namespace App\Tests\Core\Domain\Jwt;

use App\Core\Domain\Jwt\Algorithm;
use App\Core\Domain\Jwt\Key;
use App\Core\Domain\Jwt\RefusalReason;
use App\Tests\Support\Jwt\RefusalCaptureTrait;
use App\Tests\Support\Jwt\RfcVectors;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class KeyTest extends TestCase
{
    use RefusalCaptureTrait;

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function resolvedAlgorithms(): iterable
    {
        yield 'alg absent, caller HS256' => [RfcVectors::jwkJson('rfc7515-a1'), 'HS256'];
        yield 'alg HS256, caller absent' => [RfcVectors::jwkJson('rfc7515-a1', ['alg' => 'HS256']), null];
        yield 'alg HS256, caller HS256' => [RfcVectors::jwkJson('rfc7515-a1', ['alg' => 'HS256']), 'HS256'];
    }

    #[Test]
    #[DataProvider('resolvedAlgorithms')]
    public function it_should_bind_the_key_to_the_algorithm_of_the_jwk_or_of_the_caller(
        string $jwk,
        ?string $algorithm,
    ): void {
        // WHEN
        $key = Key::fromJwk($jwk, $algorithm);

        // THEN
        self::assertSame(Algorithm::HS256, $key->algorithm());
    }

    /**
     * @return iterable<string, array{string, ?string, RefusalReason}>
     */
    public static function unresolvedAlgorithms(): iterable
    {
        $withAlg = static fn(string $alg): string => RfcVectors::jwkJson('rfc7515-a1', ['alg' => $alg]);

        yield 'alg absent, caller absent' => [RfcVectors::jwkJson('rfc7515-a1'), null, RefusalReason::AlgorithmRequired];
        yield 'alg HS256, caller RS256' => [$withAlg('HS256'), 'RS256', RefusalReason::KeyAlgorithmMismatch];
        yield 'alg RS256, caller absent' => [$withAlg('RS256'), null, RefusalReason::KeyAlgorithmMismatch];
        yield 'alg none, caller absent' => [$withAlg('none'), null, RefusalReason::UnsupportedAlgorithm];
        yield 'alg absent, caller HS512' => [RfcVectors::jwkJson('rfc7515-a1'), 'HS512', RefusalReason::UnsupportedAlgorithm];
        yield 'alg absent, caller hs256' => [RfcVectors::jwkJson('rfc7515-a1'), 'hs256', RefusalReason::UnsupportedAlgorithm];
        yield 'oct key, caller RS256' => [RfcVectors::jwkJson('rfc7515-a1'), 'RS256', RefusalReason::KeyAlgorithmMismatch];
        yield 'oct key, caller ES256' => [RfcVectors::jwkJson('rfc7515-a1'), 'ES256', RefusalReason::KeyAlgorithmMismatch];
        yield 'EC key, caller HS256' => [RfcVectors::jwkJson('rfc7515-a3'), 'HS256', RefusalReason::KeyAlgorithmMismatch];
        yield 'RSA key, caller HS256' => [RfcVectors::jwkJson('rfc7515-a2'), 'HS256', RefusalReason::KeyAlgorithmMismatch];
    }

    #[Test]
    #[DataProvider('unresolvedAlgorithms')]
    public function it_should_refuse_a_key_whose_algorithm_cannot_be_resolved(
        string $jwk,
        ?string $algorithm,
        RefusalReason $expected,
    ): void {
        // WHEN
        $refusal = self::captureRefusal(static fn() => Key::fromJwk($jwk, $algorithm));

        // THEN
        self::assertSame($expected, $refusal->reason);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedKeys(): iterable
    {
        $k = RfcVectors::jwk('rfc7515-a1')['k'];

        yield 'a JSON array' => ['[]', 'HS256'];
        yield 'a JSON string' => ['"abc"', 'HS256'];
        yield 'not JSON' => ['pas du JSON', 'HS256'];
        yield 'without kty' => [RfcVectors::jwkJson('rfc7515-a1', remove: ['kty']), 'HS256'];
        yield 'kty is a number' => [RfcVectors::jwkJson('rfc7515-a1', ['kty' => 1]), 'HS256'];
        yield 'without k' => [RfcVectors::jwkJson('rfc7515-a1', remove: ['k']), 'HS256'];
        yield 'k is a number' => [RfcVectors::jwkJson('rfc7515-a1', ['k' => 42]), 'HS256'];
        yield 'k followed by "="' => [RfcVectors::jwkJson('rfc7515-a1', ['k' => \is_string($k) ? $k . '=' : '']), 'HS256'];
        yield 'EC key without x' => [RfcVectors::jwkJson('rfc7515-a3', remove: ['x']), 'ES256'];
        yield 'EC key without crv' => [RfcVectors::jwkJson('rfc7515-a3', remove: ['crv']), 'ES256'];
        yield 'EC key whose crv is 256' => [RfcVectors::jwkJson('rfc7515-a3', ['crv' => 256]), 'ES256'];
        yield 'RSA key without n' => [RfcVectors::jwkJson('rfc7515-a2', remove: ['n']), 'RS256'];
        yield 'RSA key without e' => [RfcVectors::jwkJson('rfc7515-a2', remove: ['e']), 'RS256'];
        yield 'RSA key whose n starts with a zero byte' => [self::rsaVariant(['n' => RfcVectors::b64("\x00" . self::rsaMember('n'))]), 'RS256'];
        yield 'RSA key whose d starts with a zero byte' => [self::rsaVariant(['d' => RfcVectors::b64("\x00" . self::rsaMember('d'))]), 'RS256'];
        yield 'alg is a number' => [RfcVectors::jwkJson('rfc7515-a1', ['alg' => 5]), 'HS256'];
        yield 'kid is a number' => [RfcVectors::jwkJson('rfc7515-a1', ['kid' => 7]), 'HS256'];
    }

    #[Test]
    #[DataProvider('malformedKeys')]
    public function it_should_refuse_a_malformed_jwk(string $jwk, string $algorithm): void
    {
        // WHEN
        $refusal = self::captureRefusal(static fn() => Key::fromJwk($jwk, $algorithm));

        // THEN
        self::assertSame(RefusalReason::MalformedKey, $refusal->reason);
    }

    #[Test]
    public function it_should_refuse_an_oct_key_shorter_than_32_bytes(): void
    {
        // GIVEN
        $jwk = self::octJwk(31);

        // WHEN
        $refusal = self::captureRefusal(static fn() => Key::fromJwk($jwk, 'HS256'));

        // THEN
        self::assertSame(RefusalReason::WeakKey, $refusal->reason);
    }

    #[Test]
    public function it_should_bind_an_oct_key_of_32_bytes(): void
    {
        // GIVEN
        $jwk = self::octJwk(32);

        // WHEN
        $key = Key::fromJwk($jwk, 'HS256');

        // THEN
        self::assertSame(Algorithm::HS256, $key->algorithm());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function permittedUsages(): iterable
    {
        yield 'use is "sig"' => [RfcVectors::jwkJson('rfc7515-a1', ['use' => 'sig'])];
        yield 'key_ops is ["sign","verify"]' => [RfcVectors::jwkJson('rfc7515-a1', ['key_ops' => ['sign', 'verify']])];
        yield 'oth is [] and crv is "P-384"' => [RfcVectors::jwkJson('rfc7515-a1', ['oth' => [], 'crv' => 'P-384'])];
    }

    #[Test]
    #[DataProvider('permittedUsages')]
    public function it_should_bind_a_key_whose_other_members_do_not_restrict_it(string $jwk): void
    {
        // WHEN
        $key = Key::fromJwk($jwk, 'HS256');

        // THEN
        self::assertSame(Algorithm::HS256, $key->algorithm());
    }

    /**
     * @return iterable<string, array{string, RefusalReason}>
     */
    public static function refusedUsages(): iterable
    {
        yield 'kty is "OKP"' => [self::variant(['kty' => 'OKP']), RefusalReason::UnsupportedKey];
        yield 'use is "enc"' => [self::variant(['use' => 'enc']), RefusalReason::UnsupportedKey];
        yield 'key_ops is ["sign","encrypt"]' => [self::variant(['key_ops' => ['sign', 'encrypt']]), RefusalReason::UnsupportedKey];
        yield 'key_ops is ["sign","sign"]' => [self::variant(['key_ops' => ['sign', 'sign']]), RefusalReason::MalformedKey];
        yield 'key_ops is "sign"' => [self::variant(['key_ops' => 'sign']), RefusalReason::MalformedKey];
        yield 'key_ops is [1]' => [self::variant(['key_ops' => [1]]), RefusalReason::MalformedKey];
        yield 'key_ops is {"a":"sign"}' => [self::variant(['key_ops' => ['a' => 'sign']]), RefusalReason::MalformedKey];
        yield 'key_ops is {"0":"sign"}' => [self::variant(['key_ops' => (object) ['0' => 'sign']]), RefusalReason::MalformedKey];
        yield 'use is "enc" and key_ops is [1]' => [self::variant(['use' => 'enc', 'key_ops' => [1]]), RefusalReason::MalformedKey];
    }

    #[Test]
    #[DataProvider('refusedUsages')]
    public function it_should_refuse_a_key_whose_type_or_usage_is_not_supported(
        string $jwk,
        RefusalReason $expected,
    ): void {
        // WHEN
        $refusal = self::captureRefusal(static fn() => Key::fromJwk($jwk, 'HS256'));

        // THEN
        self::assertSame($expected, $refusal->reason);
    }

    #[Test]
    public function it_should_read_the_last_value_of_a_duplicated_member(): void
    {
        // GIVEN
        $k = RfcVectors::jwk('rfc7515-a1')['k'];
        $jwk = '{"kty":"oct","alg":"RS256","alg":"HS256","k":"' . (\is_string($k) ? $k : '') . '"}';

        // WHEN
        $key = Key::fromJwk($jwk, null);

        // THEN
        self::assertSame(Algorithm::HS256, $key->algorithm());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function signingPermissions(): iterable
    {
        yield 'without key_ops' => [RfcVectors::jwkJson('rfc7515-a1'), true];
        yield 'key_ops is ["verify"]' => [RfcVectors::jwkJson('rfc7515-a1', ['key_ops' => ['verify']]), false];
        yield 'key_ops is ["sign"]' => [RfcVectors::jwkJson('rfc7515-a1', ['key_ops' => ['sign']]), true];
    }

    #[Test]
    #[DataProvider('signingPermissions')]
    public function it_should_let_a_key_sign_only_when_its_key_ops_allow_it(string $jwk, bool $expected): void
    {
        // GIVEN
        $key = Key::fromJwk($jwk, 'HS256');

        // WHEN
        $canSign = $key->canSign();

        // THEN
        self::assertSame($expected, $canSign);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function verifyingPermissions(): iterable
    {
        yield 'without key_ops' => [RfcVectors::jwkJson('rfc7515-a1'), true];
        yield 'key_ops is ["verify"]' => [RfcVectors::jwkJson('rfc7515-a1', ['key_ops' => ['verify']]), true];
        yield 'key_ops is ["sign"]' => [RfcVectors::jwkJson('rfc7515-a1', ['key_ops' => ['sign']]), false];
    }

    #[Test]
    #[DataProvider('verifyingPermissions')]
    public function it_should_let_a_key_verify_only_when_its_key_ops_allow_it(string $jwk, bool $expected): void
    {
        // GIVEN
        $key = Key::fromJwk($jwk, 'HS256');

        // WHEN
        $canVerify = $key->canVerify();

        // THEN
        self::assertSame($expected, $canVerify);
    }

    /**
     * @return iterable<string, array{string, ?string, RefusalReason}>
     */
    public static function checksInOrder(): iterable
    {
        yield 'unsupported kty before a malformed alg' => [self::variant(['kty' => 'OKP', 'alg' => 5]), 'HS256', RefusalReason::UnsupportedKey];
        yield 'unsupported use before a missing algorithm' => [self::variant(['use' => 'enc']), null, RefusalReason::UnsupportedKey];
        yield 'unsupported alg of the JWK before a mismatch' => [self::variant(['alg' => 'none']), 'RS256', RefusalReason::UnsupportedAlgorithm];
        yield 'unsupported alg of the caller before a mismatch' => [self::variant(['alg' => 'HS256']), 'HS512', RefusalReason::UnsupportedAlgorithm];
        yield 'mismatch before a weak key' => [self::octJwk(31), 'RS256', RefusalReason::KeyAlgorithmMismatch];
        yield 'malformed private members before oth' => [self::rsaVariant(['oth' => []], ['qi']), 'RS256', RefusalReason::MalformedKey];
        yield 'mismatch before a weak modulus' => [self::weakRsaJwk(), 'HS256', RefusalReason::KeyAlgorithmMismatch];
        yield 'mismatch before a point off the curve' => [self::ecVariant(['y' => self::flippedLastBit('y')]), 'HS256', RefusalReason::KeyAlgorithmMismatch];
    }

    #[Test]
    #[DataProvider('checksInOrder')]
    public function it_should_refuse_a_key_with_the_reason_of_the_first_failed_check(
        string $jwk,
        ?string $algorithm,
        RefusalReason $expected,
    ): void {
        // WHEN
        $refusal = self::captureRefusal(static fn() => Key::fromJwk($jwk, $algorithm));

        // THEN
        self::assertSame($expected, $refusal->reason);
    }

    /**
     * @return iterable<string, array{string, RefusalReason}>
     */
    public static function invalidEcKeys(): iterable
    {
        $x = self::ecMember('x');
        $y = self::ecMember('y');
        $d = self::ecMember('d');

        yield 'crv is "P-384"' => [self::ecVariant(['crv' => 'P-384']), RefusalReason::UnsupportedKey];
        yield 'crv is "P-384" and x is 48 bytes' => [self::ecVariant(['crv' => 'P-384', 'x' => RfcVectors::b64(str_repeat("\x01", 48))]), RefusalReason::UnsupportedKey];
        yield 'x is 31 bytes' => [self::ecVariant(['x' => RfcVectors::b64(substr($x, 0, 31))]), RefusalReason::MalformedKey];
        yield 'y is 33 bytes' => [self::ecVariant(['y' => RfcVectors::b64($y . "\x01")]), RefusalReason::MalformedKey];
        yield 'd is 31 bytes' => [self::ecVariant(['d' => RfcVectors::b64(substr($d, 0, 31))]), RefusalReason::MalformedKey];
        yield 'the last bit of y is flipped' => [self::ecVariant(['y' => self::flippedLastBit('y')]), RefusalReason::InvalidKey];
        yield 'd is replaced by 32 bytes of 0x01' => [self::ecVariant(['d' => RfcVectors::b64(str_repeat("\x01", 32))]), RefusalReason::InvalidKey];
    }

    #[Test]
    #[DataProvider('invalidEcKeys')]
    public function it_should_refuse_an_invalid_ec_key(string $jwk, RefusalReason $expected): void
    {
        // WHEN
        $refusal = self::captureRefusal(static fn() => Key::fromJwk($jwk, 'ES256'));

        // THEN
        self::assertSame($expected, $refusal->reason);
    }

    #[Test]
    public function it_should_bind_a_private_ec_key_that_can_sign(): void
    {
        // WHEN
        $key = Key::fromJwk(RfcVectors::jwkJson('rfc7515-a3'), 'ES256');

        // THEN
        self::assertSame(Algorithm::ES256, $key->algorithm());
        self::assertTrue($key->canSign());
    }

    #[Test]
    public function it_should_let_a_public_ec_key_verify_but_not_sign(): void
    {
        // WHEN
        $key = Key::fromJwk(RfcVectors::jwkJson('rfc7515-a3', remove: ['d']), 'ES256');

        // THEN
        self::assertFalse($key->canSign());
        self::assertTrue($key->canVerify());
    }

    #[Test]
    public function it_should_refuse_an_rsa_key_whose_modulus_is_shorter_than_2048_bits(): void
    {
        // GIVEN
        $jwk = self::weakRsaJwk();

        // WHEN
        $refusal = self::captureRefusal(static fn() => Key::fromJwk($jwk, 'RS256'));

        // THEN
        self::assertSame(RefusalReason::WeakKey, $refusal->reason);
    }

    #[Test]
    public function it_should_bind_a_public_rsa_key_whose_modulus_is_2048_bits(): void
    {
        // WHEN
        $key = Key::fromJwk(RfcVectors::publicJwkJson('rfc7515-a2'), 'RS256');

        // THEN
        self::assertSame(Algorithm::RS256, $key->algorithm());
    }

    #[Test]
    public function it_should_bind_a_private_rsa_key_without_its_prime_factors(): void
    {
        // WHEN
        $key = Key::fromJwk(RfcVectors::jwkJson('rfc7515-a2', remove: ['p', 'q', 'dp', 'dq', 'qi']), 'RS256');

        // THEN
        self::assertSame(Algorithm::RS256, $key->algorithm());
        self::assertTrue($key->canSign());
    }

    /**
     * @return iterable<string, array{string, RefusalReason}>
     */
    public static function invalidRsaPrivateMembers(): iterable
    {
        yield 'qi is removed' => [self::rsaVariant(remove: ['qi']), RefusalReason::MalformedKey];
        yield 'd is removed, p and q remain' => [self::rsaVariant(remove: ['d']), RefusalReason::MalformedKey];
        yield 'oth is []' => [self::rsaVariant(['oth' => []]), RefusalReason::UnsupportedKey];
        yield 'p alone, without d and the four others' => [self::rsaVariant(remove: ['d', 'q', 'dp', 'dq', 'qi']), RefusalReason::MalformedKey];
    }

    #[Test]
    #[DataProvider('invalidRsaPrivateMembers')]
    public function it_should_refuse_an_rsa_key_whose_private_members_are_incomplete(
        string $jwk,
        RefusalReason $expected,
    ): void {
        // WHEN
        $refusal = self::captureRefusal(static fn() => Key::fromJwk($jwk, 'RS256'));

        // THEN
        self::assertSame($expected, $refusal->reason);
    }

    #[Test]
    public function it_should_let_a_public_rsa_key_verify_but_not_sign(): void
    {
        // WHEN
        $key = Key::fromJwk(RfcVectors::publicJwkJson('rfc7515-a2'), 'RS256');

        // THEN
        self::assertFalse($key->canSign());
        self::assertTrue($key->canVerify());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function reproducibleVectors(): iterable
    {
        yield 'rfc7515-a1' => ['rfc7515-a1', 'HS256'];
        yield 'rfc7515-a2' => ['rfc7515-a2', 'RS256'];
        yield 'rfc7520-41' => ['rfc7520-41', 'RS256'];
        yield 'rfc7520-44' => ['rfc7520-44', 'HS256'];
    }

    #[Test]
    #[DataProvider('reproducibleVectors')]
    public function it_should_reproduce_the_published_signature_of_a_vector(string $vector, string $algorithm): void
    {
        // GIVEN
        $key = Key::fromJwk(RfcVectors::jwkJson($vector), $algorithm);
        [$header, $payload, $signature] = explode('.', RfcVectors::token($vector));

        // WHEN
        $signed = $key->sign($header . '.' . $payload);

        // THEN
        self::assertSame($signature, RfcVectors::b64($signed));
    }

    #[Test]
    public function it_should_ignore_an_unknown_member_of_the_jwk(): void
    {
        // GIVEN
        $key = Key::fromJwk(RfcVectors::jwkJson('rfc7515-a1', ['x5u' => 'https://attacker.example/key', 'foo' => ['bar' => 1]]), 'HS256');
        [$header, $payload, $signature] = explode('.', RfcVectors::token('rfc7515-a1'));

        // WHEN
        $signed = $key->sign($header . '.' . $payload);

        // THEN
        self::assertSame(Algorithm::HS256, $key->algorithm());
        self::assertSame($signature, RfcVectors::b64($signed));
    }

    #[Test]
    public function it_should_accept_the_published_signature_of_its_signing_input(): void
    {
        // GIVEN
        $key = Key::fromJwk(RfcVectors::jwkJson('rfc7515-a1'), 'HS256');
        [$signingInput, $signature] = self::signedVector('rfc7515-a1');

        // WHEN
        $verified = $key->verify($signingInput, $signature);

        // THEN
        self::assertTrue($verified);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function mismatchedSignatures(): iterable
    {
        [$signingInput, $signature] = self::signedVector('rfc7515-a1');

        yield 'one byte of the signing input changed' => [substr_replace($signingInput, 'f', 0, 1), $signature];
        yield 'the signature cut to its first 31 bytes' => [$signingInput, substr($signature, 0, 31)];
        yield 'an empty signature' => [$signingInput, ''];
    }

    #[Test]
    #[DataProvider('mismatchedSignatures')]
    public function it_should_reject_a_signature_that_does_not_match_its_signing_input(
        string $signingInput,
        string $signature,
    ): void {
        // GIVEN
        $key = Key::fromJwk(RfcVectors::jwkJson('rfc7515-a1'), 'HS256');

        // WHEN
        $verified = $key->verify($signingInput, $signature);

        // THEN
        self::assertFalse($verified);
    }

    #[Test]
    public function it_should_refuse_to_sign_with_a_key_whose_key_ops_do_not_allow_it(): void
    {
        // GIVEN
        $key = Key::fromJwk(RfcVectors::jwkJson('rfc7515-a1', ['key_ops' => ['verify']]), 'HS256');

        // WHEN
        $refusal = self::captureRefusal(static fn() => $key->sign('a.b'));

        // THEN
        self::assertSame(RefusalReason::KeyCannotSign, $refusal->reason);
    }

    #[Test]
    public function it_should_refuse_to_verify_with_a_key_whose_key_ops_do_not_allow_it(): void
    {
        // GIVEN
        $key = Key::fromJwk(RfcVectors::jwkJson('rfc7515-a1', ['key_ops' => ['sign']]), 'HS256');
        [$signingInput, $signature] = self::signedVector('rfc7515-a1');

        // WHEN
        $refusal = self::captureRefusal(static fn() => $key->verify($signingInput, $signature));

        // THEN
        self::assertSame(RefusalReason::KeyCannotVerify, $refusal->reason);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function publicForms(): iterable
    {
        $member = self::writtenMember(...);

        yield 'RSA key with kid' => [
            RfcVectors::jwkJson('rfc7520-41'),
            'RS256',
            '{"kty":"RSA","alg":"RS256","kid":"bilbo.baggins@hobbiton.example","n":"' . $member('rfc7520-41', 'n') . '","e":"AQAB"}',
        ];
        yield 'EC key without kid' => [
            RfcVectors::jwkJson('rfc7515-a3'),
            'ES256',
            '{"kty":"EC","alg":"ES256","crv":"P-256","x":"' . $member('rfc7515-a3', 'x') . '","y":"' . $member('rfc7515-a3', 'y') . '"}',
        ];
        yield 'complete private RSA key without kid' => [
            RfcVectors::jwkJson('rfc7515-a2'),
            'RS256',
            '{"kty":"RSA","alg":"RS256","n":"' . $member('rfc7515-a2', 'n') . '","e":"AQAB"}',
        ];
    }

    #[Test]
    #[DataProvider('publicForms')]
    public function it_should_write_only_the_public_members_of_an_asymmetric_key(
        string $jwk,
        string $algorithm,
        string $expected,
    ): void {
        // GIVEN
        $key = Key::fromJwk($jwk, $algorithm);

        // WHEN
        $publicJwk = $key->publicJwk();

        // THEN
        self::assertSame($expected, $publicJwk);
    }

    #[Test]
    public function it_should_refuse_the_public_form_of_a_symmetric_key(): void
    {
        // GIVEN
        $key = Key::fromJwk(RfcVectors::jwkJson('rfc7515-a1'), 'HS256');

        // WHEN
        $refusal = self::captureRefusal(static fn() => $key->publicJwk());

        // THEN
        self::assertSame(RefusalReason::NoPublicForm, $refusal->reason);
    }

    /**
     * Splits the JWS of the vector into its signing input and the raw bytes of its signature.
     *
     * @return array{string, string}
     */
    private static function signedVector(string $vector): array
    {
        [$header, $payload, $signature] = explode('.', RfcVectors::token($vector));

        return [$header . '.' . $payload, base64_decode(strtr($signature, '-_', '+/'), true) ?: ''];
    }

    /**
     * @param array<string, mixed> $set
     */
    private static function variant(array $set): string
    {
        return RfcVectors::jwkJson('rfc7515-a1', $set);
    }

    /**
     * @param array<string, mixed> $set
     */
    private static function ecVariant(array $set): string
    {
        return RfcVectors::jwkJson('rfc7515-a3', $set);
    }

    /**
     * @return string the raw bytes of a member of the EC key of the vector rfc7515-a3
     */
    private static function ecMember(string $name): string
    {
        $member = RfcVectors::jwk('rfc7515-a3')[$name];

        return \is_string($member) ? (string) base64_decode(strtr($member, '-_', '+/'), true) : '';
    }

    /**
     * @param array<string, mixed> $set
     * @param list<string>         $remove
     */
    private static function rsaVariant(array $set = [], array $remove = []): string
    {
        return RfcVectors::jwkJson('rfc7515-a2', $set, $remove);
    }

    /**
     * @return string the raw bytes of a member of the RSA key of the vector rfc7515-a2
     */
    private static function rsaMember(string $name): string
    {
        $member = RfcVectors::jwk('rfc7515-a2')[$name];

        return \is_string($member) ? (string) base64_decode(strtr($member, '-_', '+/'), true) : '';
    }

    /**
     * @return string a base64url member of the JWK of the vector, as it is written there
     */
    private static function writtenMember(string $vector, string $name): string
    {
        $member = RfcVectors::jwk($vector)[$name];

        return \is_string($member) ? $member : '';
    }

    /**
     * The public key of the vector rfc7515-a2 whose modulus has its first byte replaced by 0x7f: 2 047 bits.
     */
    private static function weakRsaJwk(): string
    {
        return json_encode(['kty' => 'RSA', 'n' => RfcVectors::b64("\x7f" . substr(self::rsaMember('n'), 1)), 'e' => 'AQAB'], \JSON_THROW_ON_ERROR);
    }

    private static function flippedLastBit(string $name): string
    {
        $bytes = self::ecMember($name);

        return RfcVectors::b64(substr($bytes, 0, -1) . \chr(\ord($bytes[31]) ^ 1));
    }

    private static function octJwk(int $length): string
    {
        return json_encode(['kty' => 'oct', 'k' => RfcVectors::b64(str_repeat("\x01", $length))], \JSON_THROW_ON_ERROR);
    }
}
