<?php

declare(strict_types=1);

namespace App\Tests\Core\Domain\Jwt;

use App\Core\Domain\Jwt\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class JsonTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function notObjects(): iterable
    {
        yield 'an array' => ['[]'];
        yield 'a string' => ['"abc"'];
        yield 'a number' => ['42'];
        yield 'null' => ['null'];
        yield 'invalid JSON' => ['{'];
    }

    #[Test]
    #[DataProvider('notObjects')]
    public function it_should_return_null_for_a_text_that_is_not_a_json_object(string $json): void
    {
        // WHEN
        $members = Json::members($json);

        // THEN
        self::assertNull($members);
    }

    /**
     * @return iterable<string, array{string, array<mixed>}>
     */
    public static function objects(): iterable
    {
        yield 'an empty object' => ['{}', []];
        yield 'an object with one member' => ['{"a":1}', ['a' => 1]];
    }

    /**
     * @param array<mixed> $expected
     */
    #[Test]
    #[DataProvider('objects')]
    public function it_should_return_the_members_of_a_json_object(string $json, array $expected): void
    {
        // WHEN
        $members = Json::members($json);

        // THEN
        self::assertSame($expected, $members);
    }

    #[Test]
    #[DataProvider('notObjects')]
    public function it_should_return_no_object_for_a_text_that_is_not_a_json_object(string $json): void
    {
        // WHEN
        $object = Json::object($json);

        // THEN
        self::assertNull($object);
    }

    #[Test]
    public function it_should_return_an_object_for_an_empty_json_object(): void
    {
        // WHEN
        $object = Json::object('{}');

        // THEN
        self::assertEquals(new \stdClass(), $object);
    }

    #[Test]
    public function it_should_keep_a_nested_object_as_an_object_and_a_nested_array_as_a_list(): void
    {
        // WHEN
        $object = Json::object('{"a":{"0":"b"},"c":["d"]}');

        // THEN
        self::assertInstanceOf(\stdClass::class, $object);
        self::assertInstanceOf(\stdClass::class, $object->a);
        self::assertSame(['d'], $object->c);
    }
}
