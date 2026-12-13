<?php

declare(strict_types=1);

namespace App\Tests\Core\Domain\Jwt;

use App\Core\Domain\Jwt\Der;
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
