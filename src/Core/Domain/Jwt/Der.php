<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

final class Der
{
    public const int P256_INTEGER_LENGTH = 32;

    // SEQUENCE { OBJECT IDENTIFIER 1.2.840.113549.1.1.1 (rsaEncryption), NULL }
    private const string RSA_ALGORITHM = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";

    private const int LONG_FORM = 0x80;

    public static function ecdsaSignatureToRaw(string $der): string
    {
        $rLength = \ord($der[3]);

        return self::fixedLength(substr($der, 4, $rLength)) . self::fixedLength(substr($der, 6 + $rLength));
    }

    /**
     * @return string|null the DER signature, or null when the input is not R then S, 64 bytes. A longer input is
     *                     refused, not truncated: its S would lose a leading zero byte below, and could then verify
     */
    public static function rawToEcdsaSignature(string $raw): ?string
    {
        if (\strlen($raw) !== 2 * self::P256_INTEGER_LENGTH) {
            return null;
        }

        $r = substr($raw, 0, self::P256_INTEGER_LENGTH);
        $s = substr($raw, self::P256_INTEGER_LENGTH);

        return self::element("\x30", self::integer($r) . self::integer($s));
    }

    /**
     * @param string $modulus  the big-endian bytes of `n`
     * @param string $exponent the big-endian bytes of `e`
     */
    public static function rsaSubjectPublicKeyInfo(string $modulus, string $exponent): string
    {
        $publicKey = self::element("\x30", self::integer($modulus) . self::integer($exponent));

        // The content of a BIT STRING starts with its number of unused bits: none here.
        return self::element("\x30", self::RSA_ALGORITHM . self::element("\x03", "\x00" . $publicKey));
    }

    private static function fixedLength(string $integer): string
    {
        return str_pad(ltrim($integer, "\x00"), self::P256_INTEGER_LENGTH, "\x00", \STR_PAD_LEFT);
    }

    /**
     * A DER integer is signed: a leading byte with its high bit set gets a zero byte in front, to stay positive.
     * Zero, which a forged token may carry, is written with one zero byte: a DER integer is never empty.
     *
     * @return non-empty-string
     */
    private static function integer(string $bigEndian): string
    {
        $content = ltrim($bigEndian, "\x00");
        if ($content === '' || \ord($content[0]) >= 0x80) {
            $content = "\x00" . $content;
        }

        return self::element("\x02", $content);
    }

    /**
     * @param non-empty-string $content
     *
     * @return non-empty-string
     */
    private static function element(string $tag, string $content): string
    {
        return $tag . self::length(\strlen($content)) . $content;
    }

    /**
     * @param positive-int $length
     */
    private static function length(int $length): string
    {
        $bytes = ltrim(pack('N', $length), "\x00");

        return $length < self::LONG_FORM ? $bytes : pack('C', self::LONG_FORM | \strlen($bytes)) . $bytes;
    }
}
