<?php

declare(strict_types=1);

namespace App\Tests\Support\Jwt;

/**
 * Makes tokens without going through `src/`: the tests compare the code with an independent writing of the format.
 */
final class TokenForge
{
    /**
     * Signs the header and the payload with the HMAC SHA-256 of the `k` of the vector.
     */
    public static function hs256(string $vector, string $headerJson, string $payload): string
    {
        return self::hs256WithSecret(self::secret($vector), $headerJson, $payload);
    }

    /**
     * Signs the header and the payload with the HMAC SHA-256 of any secret, such as the PEM of a public key.
     */
    public static function hs256WithSecret(string $secret, string $headerJson, string $payload): string
    {
        $signingInput = RfcVectors::b64($headerJson) . '.' . RfcVectors::b64($payload);
        $signature = hash_hmac('sha256', $signingInput, $secret, true);

        return $signingInput . '.' . RfcVectors::b64($signature);
    }

    /**
     * Signs the header and the payload with RSASSA-PKCS1-v1_5 and the private RSA key of the vector, using the
     * OpenSSL digest `$algorithm`, such as `OPENSSL_ALGO_SHA512`.
     */
    public static function rsa(string $vector, string $headerJson, string $payload, int $algorithm): string
    {
        $signingInput = RfcVectors::b64($headerJson) . '.' . RfcVectors::b64($payload);
        if (!openssl_sign($signingInput, $signature, RfcVectors::rsaPrivateKey($vector), $algorithm) || !\is_string($signature)) {
            throw new \UnexpectedValueException(\sprintf('OpenSSL cannot sign with the RSA key of the vector "%s".', $vector));
        }

        return $signingInput . '.' . RfcVectors::b64($signature);
    }

    /**
     * Signs the header and the payload with ECDSA P-256 SHA-256 and the private EC key of the vector, then writes the
     * signature as R and S on 32 bytes each (RFC 7518, section 3.4), not as the DER sequence OpenSSL returns.
     */
    public static function es256(string $vector, string $headerJson, string $payload): string
    {
        $key = openssl_pkey_new(['ec' => [
            'curve_name' => 'prime256v1',
            'x' => RfcVectors::bytes($vector, 'x'),
            'y' => RfcVectors::bytes($vector, 'y'),
            'd' => RfcVectors::bytes($vector, 'd'),
        ]]) ?: throw new \UnexpectedValueException(\sprintf('OpenSSL refuses the EC key of the vector "%s".', $vector));

        $signingInput = RfcVectors::b64($headerJson) . '.' . RfcVectors::b64($payload);
        if (!openssl_sign($signingInput, $signature, $key, \OPENSSL_ALGO_SHA256) || !\is_string($signature)) {
            throw new \UnexpectedValueException(\sprintf('OpenSSL cannot sign with the EC key of the vector "%s".', $vector));
        }

        return $signingInput . '.' . RfcVectors::b64(self::rawEcdsaSignature($signature));
    }

    public static function fromParts(string $headerPart, string $payloadPart, string $signaturePart): string
    {
        return $headerPart . '.' . $payloadPart . '.' . $signaturePart;
    }

    /**
     * Reads the DER sequence of two integers that OpenSSL returns for a P-256 signature: it is shorter than 128 bytes,
     * so each length fits in one byte. Each integer loses its sign byte and is padded on the left to 32 bytes.
     */
    private static function rawEcdsaSignature(string $der): string
    {
        $raw = '';
        $offset = 2;
        for ($integer = 0; $integer < 2; ++$integer) {
            $length = \ord($der[$offset + 1]);
            $raw .= str_pad(ltrim(substr($der, $offset + 2, $length), "\x00"), 32, "\x00", \STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $raw;
    }

    private static function secret(string $vector): string
    {
        $k = RfcVectors::jwk($vector)['k'] ?? null;
        if (!\is_string($k)) {
            throw new \UnexpectedValueException(\sprintf('The vector "%s" has no secret.', $vector));
        }

        return base64_decode(strtr($k, '-_', '+/'), true) ?: throw new \UnexpectedValueException(\sprintf('The secret of the vector "%s" is not base64url.', $vector));
    }
}
