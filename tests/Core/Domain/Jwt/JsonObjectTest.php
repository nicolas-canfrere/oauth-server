<?php

declare(strict_types=1);

namespace App\Tests\Core\Domain\Jwt;

use App\Core\Domain\Jwt\JsonObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class JsonObjectTest extends TestCase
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
    public function it_should_read_no_object_from_a_text_that_is_not_a_json_object(string $json): void
    {
        // WHEN
        $object = JsonObject::fromJson($json);

        // THEN
        self::assertNull($object);
    }

    #[Test]
    public function it_should_read_an_empty_json_object(): void
    {
        // WHEN
        $object = JsonObject::fromJson('{}');

        // THEN
        self::assertNotNull($object);
        self::assertSame([], $object->members());
        self::assertSame([], $object->toArray());
    }

    #[Test]
    public function it_should_tell_a_member_that_is_present_from_one_that_is_absent(): void
    {
        // WHEN
        $object = JsonObject::fromJson('{"a":1,"b":null}');

        // THEN
        self::assertNotNull($object);
        self::assertTrue($object->has('a'));
        self::assertSame(1, $object->value('a'));
        self::assertTrue($object->has('b'));
        self::assertNull($object->value('b'));
        self::assertFalse($object->has('c'));
        self::assertNull($object->value('c'));
    }

    #[Test]
    public function it_should_keep_a_nested_object_apart_from_a_nested_array(): void
    {
        // WHEN
        $object = JsonObject::fromJson('{"a":{"0":"b"},"c":["d"]}');

        // THEN
        self::assertNotNull($object);
        self::assertEquals((object) ['0' => 'b'], $object->value('a'));
        self::assertSame(['d'], $object->value('c'));
    }

    #[Test]
    public function it_should_give_the_whole_object_in_array_mode(): void
    {
        // GIVEN
        $object = JsonObject::fromJson('{"a":{"0":"b"},"c":["d"],"e":1}');
        self::assertNotNull($object);

        // WHEN
        $array = $object->toArray();

        // THEN
        self::assertSame(['a' => ['b'], 'c' => ['d'], 'e' => 1], $array);
    }

    #[Test]
    public function it_should_keep_the_last_value_of_a_duplicated_name(): void
    {
        // WHEN
        $object = JsonObject::fromJson('{"a":1,"a":2}');

        // THEN
        self::assertNotNull($object);
        self::assertSame(2, $object->value('a'));
        self::assertSame(['a' => 2], $object->members());
    }
}
