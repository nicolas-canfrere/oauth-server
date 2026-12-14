<?php

declare(strict_types=1);

namespace App\Tests\Support\Jwt;

/**
 * Three P-256 private keys, made for the tests and protecting nothing, for which OpenSSL returns 31 bytes for `x`, `y`
 * or `d`. The expected values, padded to 32 bytes, come from `openssl pkey -text -noout`, outside the project.
 */
final class PaddedEcKeys
{
    /**
     * @return array<string, array{pem: string, x: string, y: string, d: string}>
     */
    public static function all(): array
    {
        return [
            'short x' => [
                'pem' => <<<'PEM'
                    -----BEGIN PRIVATE KEY-----
                    MIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQgtFh8X5yper/8V1OT
                    xZF/34EzA36mrsR97OqFaHMX8L6hRANCAAQAnmKE93ck0eGVlq/f7r2+i3fYqbHx
                    nV5kcbdSQvJvw16QWRKY8yJrVrUFVif19YKYCcBdNg3TdT/QTmWvUFiv
                    -----END PRIVATE KEY-----
                    PEM,
                'x' => 'AJ5ihPd3JNHhlZav3-69vot32Kmx8Z1eZHG3UkLyb8M',
                'y' => 'XpBZEpjzImtWtQVWJ_X1gpgJwF02DdN1P9BOZa9QWK8',
                'd' => 'tFh8X5yper_8V1OTxZF_34EzA36mrsR97OqFaHMX8L4',
            ],
            'short y' => [
                'pem' => <<<'PEM'
                    -----BEGIN PRIVATE KEY-----
                    MIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQg0JIZ1hAiosxFrud4
                    +nJZ6za/+gYFRx6CaXpXzHMoOy2hRANCAAQZcbTCkzezmpy/ZLYj5ADnwNBgK90G
                    oI0V/WyloK/f7QCphAdsi80o2OTdcipqFtB9cGQEuKsYsDOzZo1EZ7is
                    -----END PRIVATE KEY-----
                    PEM,
                'x' => 'GXG0wpM3s5qcv2S2I-QA58DQYCvdBqCNFf1spaCv3-0',
                'y' => 'AKmEB2yLzSjY5N1yKmoW0H1wZAS4qxiwM7NmjURnuKw',
                'd' => '0JIZ1hAiosxFrud4-nJZ6za_-gYFRx6CaXpXzHMoOy0',
            ],
            'short d' => [
                'pem' => <<<'PEM'
                    -----BEGIN PRIVATE KEY-----
                    MIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQgAP+fykRu92gwsW78
                    83zRDy5gAqRDQDOewq6MgC70flWhRANCAAQPpQKKU6gZDpHwERLJDQykx8Zhb7PG
                    yCpqANY2nG1QBa0bsau2eHsgXBRbirDnB2HEbT0kXk+or4hgZIAcyW3b
                    -----END PRIVATE KEY-----
                    PEM,
                'x' => 'D6UCilOoGQ6R8BESyQ0MpMfGYW-zxsgqagDWNpxtUAU',
                'y' => 'rRuxq7Z4eyBcFFuKsOcHYcRtPSReT6iviGBkgBzJbds',
                'd' => 'AP-fykRu92gwsW7883zRDy5gAqRDQDOewq6MgC70flU',
            ],
        ];
    }
}
