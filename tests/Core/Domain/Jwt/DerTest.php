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
        self::assertSame(bin2hex($der), bin2hex($converted));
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
        self::assertSame($expectedDer, bin2hex($converted));
    }

    #[Test]
    public function it_should_write_the_rsa_subject_public_key_info_that_openssl_writes(): void
    {
        // GIVEN
        $jwk = RfcVectors::jwk('rfc7515-a2');
        $expected = self::pemBody(RfcVectors::rsaPublicPem('rfc7515-a2'));

        // WHEN
        $der = Der::rsaSubjectPublicKeyInfo(self::bytes($jwk['n']), self::bytes($jwk['e']));

        // THEN
        self::assertSame(bin2hex($expected), bin2hex($der));
    }

    /**
     * Moduli whose DER lengths sit on each side of 128, the limit between the short and the long form.
     *
     * @return iterable<string, array{string}>
     */
    public static function moduliAroundTheLongForm(): iterable
    {
        yield 'modulus of 2 bytes: every length is short' => [str_repeat("\x01", 2)];
        yield 'modulus of 127 bytes: its length is short' => [str_repeat("\x01", 127)];
        yield 'modulus of 128 bytes: its length is long' => [str_repeat("\x01", 128)];
    }

    #[Test]
    #[DataProvider('moduliAroundTheLongForm')]
    public function it_should_write_each_der_length_as_openssl_writes_it(string $modulus): void
    {
        // GIVEN
        $exponent = "\x01\x00\x01";
        $expected = self::openSslSubjectPublicKeyInfo($modulus, $exponent);

        // WHEN
        $der = Der::rsaSubjectPublicKeyInfo($modulus, $exponent);

        // THEN
        self::assertSame(bin2hex($expected), bin2hex($der));
    }

    /**
     * OpenSSL builds an RSA key from any members, without checking them: the `d` here only makes the key private, the
     * form OpenSSL accepts from its members.
     */
    private static function openSslSubjectPublicKeyInfo(string $modulus, string $exponent): string
    {
        $key = openssl_pkey_new(['rsa' => ['n' => $modulus, 'e' => $exponent, 'd' => "\x03"]]);
        $details = $key === false ? false : openssl_pkey_get_details($key);
        if ($details === false || !\is_string($details['key'] ?? null)) {
            throw new \UnexpectedValueException('OpenSSL refuses the RSA key.');
        }

        return self::pemBody($details['key']);
    }

    private static function pemBody(string $pem): string
    {
        return (string) base64_decode(preg_replace('/-----[A-Z ]+-----|\s/', '', $pem) ?? '', true);
    }

    private static function bytes(mixed $member): string
    {
        return \is_string($member) ? (string) base64_decode(strtr($member, '-_', '+/'), true) : '';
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
