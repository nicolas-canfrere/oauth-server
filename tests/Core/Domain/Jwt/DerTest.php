<?php

declare(strict_types=1);

namespace App\Tests\Core\Domain\Jwt;

use App\Core\Domain\Jwt\Der;
use App\Tests\Support\Jwt\RfcVectors;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DerTest extends TestCase
{
    /**
     * Each case gives R and S as the shortest big-endian writing of the integer, the DER signature that OpenSSL
     * writes for them, and their 64-byte R‖S form.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function signatures(): iterable
    {
        yield 'R and S of 32 bytes, high bit clear' => self::signature(
            "\x7f" . str_repeat("\x5a", 31),
            "\x7f" . str_repeat("\xa5", 31),
        );
        yield 'R and S of 32 bytes, high bit set' => self::signature(
            "\x80" . str_repeat("\x5a", 31),
            "\xff" . str_repeat("\xa5", 31),
        );
        yield 'R of 31 bytes, S of 30 bytes with high bit set' => self::signature(
            "\x01" . str_repeat("\x5a", 30),
            "\x80" . str_repeat("\xa5", 29),
        );
        yield 'R of one byte' => self::signature(
            "\x01",
            "\x01" . str_repeat("\xa5", 31),
        );
    }

    #[Test]
    #[DataProvider('signatures')]
    public function it_should_convert_a_der_ecdsa_signature_into_r_and_s_of_32_bytes_each(
        string $der,
        string $raw,
    ): void {
        // WHEN
        $converted = Der::ecdsaSignatureToRaw($der);

        // THEN
        self::assertSame(bin2hex($raw), bin2hex($converted));
    }

    #[Test]
    #[DataProvider('signatures')]
    public function it_should_convert_r_and_s_back_into_the_der_ecdsa_signature(string $der, string $raw): void
    {
        // WHEN
        $converted = Der::rawToEcdsaSignature($raw);

        // THEN
        self::assertSame(bin2hex($der), bin2hex((string) $converted));
    }

    /**
     * The R‖S form of each case is not read here: the round trip makes its own.
     */
    #[Test]
    #[DataProvider('signatures')]
    public function it_should_give_back_the_der_ecdsa_signature_after_a_round_trip_through_r_and_s(
        string $der,
        string $raw,
    ): void {
        // WHEN
        $converted = Der::rawToEcdsaSignature(Der::ecdsaSignatureToRaw($der));

        // THEN
        self::assertSame(bin2hex($der), bin2hex((string) $converted));
    }

    /**
     * A forged token may carry R or S equal to zero: a zero DER integer is written `02 01 00`, never without content.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function signaturesWithAZeroInteger(): iterable
    {
        yield 'R and S of zero' => [str_repeat("\x00", 64), '3006020100020100'];
        yield 'R of zero' => [
            str_repeat("\x00", 32) . str_repeat("\x01", 32),
            '30250201000220' . str_repeat('01', 32),
        ];
    }

    #[Test]
    #[DataProvider('signaturesWithAZeroInteger')]
    public function it_should_write_a_zero_r_or_s_as_a_one_byte_der_integer(string $raw, string $expectedDer): void
    {
        // WHEN
        $converted = Der::rawToEcdsaSignature($raw);

        // THEN
        self::assertSame($expectedDer, bin2hex((string) $converted));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function signaturesOfAnotherLength(): iterable
    {
        yield 'empty' => [''];
        yield '63 bytes' => [str_repeat("\x01", 63)];
        yield '65 bytes, the last one zero' => [str_repeat("\x01", 64) . "\x00"];
        yield '65 bytes, a zero byte before S' => [str_repeat("\x01", 32) . "\x00" . str_repeat("\x01", 32)];
    }

    #[Test]
    #[DataProvider('signaturesOfAnotherLength')]
    public function it_should_convert_no_signature_that_is_not_64_bytes_long(string $raw): void
    {
        // WHEN
        $converted = Der::rawToEcdsaSignature($raw);

        // THEN
        self::assertNull($converted);
    }

    #[Test]
    public function it_should_write_the_rsa_subject_public_key_info_that_openssl_writes(): void
    {
        // GIVEN
        $expected = self::pemBody(RfcVectors::rsaPublicPem('rfc7515-a2'));

        // WHEN
        $der = Der::rsaSubjectPublicKeyInfo(RfcVectors::bytes('rfc7515-a2', 'n'), RfcVectors::bytes('rfc7515-a2', 'e'));

        // THEN
        self::assertSame(bin2hex($expected), bin2hex($der));
    }

    /**
     * Moduli whose DER lengths sit on each side of 128, the limit between the short and the long form, with the
     * exponent 65537. Each expected value is the `SubjectPublicKeyInfo` that OpenSSL writes for this key: the
     * algorithm `300d06092a864886f70d0101010500`, then the BIT STRING `03`, its length and `00`, then the SEQUENCE of
     * the INTEGER `n` and the INTEGER `e`, `0203010001`.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function moduliAroundTheLongForm(): iterable
    {
        yield 'modulus of 2 bytes: every length is short' => [
            str_repeat("\x01", 2),
            '301d300d06092a864886f70d0101010500030c003009020201010203010001',
        ];
        yield 'modulus of 127 bytes: its length is short' => [
            str_repeat("\x01", 127),
            '30819c300d06092a864886f70d010101050003818a00308186027f' . str_repeat('01', 127) . '0203010001',
        ];
        yield 'modulus of 128 bytes: its length is long' => [
            str_repeat("\x01", 128),
            '30819e300d06092a864886f70d010101050003818c00308188028180' . str_repeat('01', 128) . '0203010001',
        ];
    }

    #[Test]
    #[DataProvider('moduliAroundTheLongForm')]
    public function it_should_write_each_der_length_as_openssl_writes_it(string $modulus, string $expected): void
    {
        // WHEN
        $der = Der::rsaSubjectPublicKeyInfo($modulus, "\x01\x00\x01");

        // THEN
        self::assertSame($expected, bin2hex($der));
    }

    private static function pemBody(string $pem): string
    {
        return (string) base64_decode(preg_replace('/-----[A-Z ]+-----|\s/', '', $pem) ?? '', true);
    }

    /**
     * @return array{string, string}
     */
    private static function signature(string $r, string $s): array
    {
        $body = self::derInteger($r) . self::derInteger($s);

        return [
            self::derElement("\x30", $body),
            str_pad($r, 32, "\x00", \STR_PAD_LEFT) . str_pad($s, 32, "\x00", \STR_PAD_LEFT),
        ];
    }

    private static function derInteger(string $bytes): string
    {
        $content = \ord($bytes[0]) >= 0x80 ? "\x00" . $bytes : $bytes;

        return self::derElement("\x02", $content);
    }

    private static function derElement(string $tag, string $content): string
    {
        return $tag . pack('C', \strlen($content)) . $content;
    }
}
