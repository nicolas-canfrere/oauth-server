<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

/**
 * Converts an ECDSA P-256 signature between the DER `SEQUENCE { INTEGER r, INTEGER s }` written by OpenSSL and the
 * 64-byte R‖S form of JWS (RFC 7518, section 3.4). With P-256, every DER length fits in one byte. The input always
 * comes from `openssl_sign` or from a signature already checked to be 64 bytes long: its shape is not checked again.
 */
final class Der
{
    private const int INTEGER_LENGTH = 32;

    public static function ecdsaSignatureToRaw(string $der): string
    {
        $rLength = \ord($der[3]);

        return self::fixedLength(substr($der, 4, $rLength)) . self::fixedLength(substr($der, 6 + $rLength));
    }

    public static function rawToEcdsaSignature(string $raw): string
    {
        $r = substr($raw, 0, self::INTEGER_LENGTH);
        $s = substr($raw, self::INTEGER_LENGTH);

        return self::element("\x30", self::integer($r) . self::integer($s));
    }

    private static function fixedLength(string $integer): string
    {
        return str_pad(ltrim($integer, "\x00"), self::INTEGER_LENGTH, "\x00", \STR_PAD_LEFT);
    }

    /**
     * A DER integer is signed: a leading byte with its high bit set gets a zero byte in front, to stay positive.
     * Zero, which a forged token may carry, is written with one zero byte: a DER integer is never empty.
     */
    private static function integer(string $fixedLength): string
    {
        $content = ltrim($fixedLength, "\x00");
        if ($content === '' || \ord($content[0]) >= 0x80) {
            $content = "\x00" . $content;
        }

        return self::element("\x02", $content);
    }

    private static function element(string $tag, string $content): string
    {
        return $tag . pack('C', \strlen($content)) . $content;
    }
}
