<?php

declare(strict_types=1);

namespace App\Tests\Core\Domain\Jwt;

use App\Core\Domain\Jwt\Base64Url;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class Base64UrlTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function encodings(): iterable
    {
        yield 'empty' => ['', ''];
        yield 'one byte, no padding' => ['A', 'QQ'];
        yield 'url-safe alphabet' => ["\xfb\xff", '-_8'];
        yield 'three bytes' => ["\x00\x00\x00", 'AAAA'];
    }

    #[Test]
    #[DataProvider('encodings')]
    public function it_should_encode_bytes_in_base64url_without_padding(string $bytes, string $expected): void
    {
        // GIVEN
        $input = $bytes;

        // WHEN
        $text = Base64Url::encode($input);

        // THEN
        self::assertSame($expected, $text);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function decodings(): iterable
    {
        yield 'one byte' => ['QQ', 'A'];
        yield 'empty' => ['', ''];
        yield 'url-safe alphabet' => ['-_8', "\xfb\xff"];
    }

    #[Test]
    #[DataProvider('decodings')]
    public function it_should_decode_strict_base64url_into_bytes(string $text, string $expected): void
    {
        // GIVEN
        $input = $text;

        // WHEN
        $bytes = Base64Url::decode($input);

        // THEN
        self::assertSame($expected, $bytes);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonStrictTexts(): iterable
    {
        yield 'trailing new line' => ["QQ\n"];
        yield 'trailing space' => ['QQ '];
        yield 'padding' => ['QQ=='];
        yield 'plus of the standard alphabet' => ['Q+'];
        yield 'slash of the standard alphabet' => ['Q/8'];
        yield 'truncated quantum' => ['Q'];
        yield 'other writing of the same byte' => ['QR'];
    }

    #[Test]
    #[DataProvider('nonStrictTexts')]
    public function it_should_reject_a_text_that_is_not_strict_base64url(string $text): void
    {
        // GIVEN
        $input = $text;

        // WHEN
        $bytes = Base64Url::decode($input);

        // THEN
        self::assertNull($bytes);
    }
}
