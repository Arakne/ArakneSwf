<?php

namespace Arakne\Tests\Swf\Avm\Api;

use Arakne\Swf\Avm\Api\ScriptObject;
use Arakne\Swf\Avm\Api\ScriptString;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ScriptStringTest extends TestCase
{
    #[Test]
    #[DataProvider('provideStringValues')]
    public function stringValueAndLength(string $value, int $length): void
    {
        $string = new ScriptString($value);

        $this->assertSame($value, (string) $string);
        $this->assertSame($value, $string->jsonSerialize());
        $this->assertSame($length, $string->length);
        $this->assertSame($length, $string['length']);
        $this->assertTrue(isset($string->length));
        $this->assertTrue(isset($string['length']));
    }

    public static function provideStringValues(): array
    {
        return [
            'empty string' => ['', 0],
            'ASCII string' => ['hello', 5],
            'zero string' => ['0', 1],
            'whitespace' => [' ', 1],
            'newline' => ["a\nb", 3],
            'embedded null byte' => ["a\0b", 3],
        ];
    }

    #[Test]
    public function jsonEncoding(): void
    {
        $string = new ScriptString("a\"b\n");
        $string['custom'] = 42;

        $this->assertSame('"a\\"b\\n"', json_encode($string));
        $this->assertSame('["hello",""]', json_encode([new ScriptString('hello'), new ScriptString('')]));
    }

    #[Test]
    #[DataProvider('provideUnassignedOffsets')]
    public function numericOffsetsDoNotExposeCharacters(int|string $offset): void
    {
        $string = new ScriptString('abc');

        $this->assertFalse(isset($string[$offset]));
        $this->assertNull($string[$offset]);
        $this->assertSame('abc', (string) $string);
    }

    public static function provideUnassignedOffsets(): array
    {
        return [
            'first numeric offset' => [0],
            'first numeric string offset' => ['0'],
            'middle offset' => [1],
            'last offset' => [2],
            'negative offset' => [-1],
            'offset equal to length' => [3],
            'offset beyond length' => [100],
            'missing named property' => ['missing'],
        ];
    }

    #[Test]
    #[DataProvider('providePropertyValues')]
    public function customProperties(mixed $value): void
    {
        $string = new ScriptString('abc');
        $string['fromBrackets'] = $value;
        $string->fromMember = $value;

        $this->assertSame($value, $string->fromBrackets);
        $this->assertSame($value, $string['fromBrackets']);
        $this->assertSame($value, $string->fromMember);
        $this->assertSame($value, $string['fromMember']);
        $this->assertSame($value !== null, isset($string['fromBrackets']));
        $this->assertSame($value !== null, isset($string->fromMember));
        $this->assertSame('abc', (string) $string);
        $this->assertSame(3, $string->length);
    }

    public static function providePropertyValues(): array
    {
        return [
            'integer' => [42],
            'zero' => [0],
            'string' => ['hello'],
            'false' => [false],
            'null' => [null],
            'object preserves identity' => [new ScriptObject(['answer' => 42])],
        ];
    }

    #[Test]
    public function numericPropertiesDoNotChangeStringValue(): void
    {
        $string = new ScriptString('abc');
        $string[0] = 'replacement';
        $string[-1] = 'negative';

        $this->assertSame('replacement', $string['0']);
        $this->assertSame('replacement', $string->{'0'});
        $this->assertSame('negative', $string[-1]);
        $this->assertTrue(isset($string[0]));
        $this->assertSame('a', $string->charAt(0));
        $this->assertSame('abc', (string) $string);
        $this->assertSame(3, $string->length);
    }

    #[Test]
    public function unsetPropertyThroughBrackets(): void
    {
        $string = new ScriptString('abc');
        $string['custom'] = 42;

        unset($string['custom']);

        $this->assertFalse(isset($string['custom']));
        $this->assertNull($string->custom);
        $this->assertSame('abc', (string) $string);
    }

    #[Test]
    public function unsetPropertyThroughMemberAccess(): void
    {
        $string = new ScriptString('abc');
        $string->custom = 42;

        unset($string->custom);

        $this->assertFalse(isset($string['custom']));
        $this->assertNull($string->custom);
    }

    #[Test]
    public function lengthCannotBeChangedThroughBrackets(): void
    {
        $string = new ScriptString('abc');
        $string['length'] = 100;

        $this->assertSame(3, $string['length']);
        $this->assertSame(3, $string->length);

        unset($string['length']);

        $this->assertTrue(isset($string['length']));
        $this->assertSame(3, $string['length']);
        $this->assertSame('abc', (string) $string);
    }

    #[Test]
    public function customPropertiesBelongToTheirInstance(): void
    {
        $first = new ScriptString('abc');
        $second = new ScriptString('abc');
        $first['custom'] = 42;

        $this->assertFalse(isset($second['custom']));
        $this->assertNull($second->custom);
        $this->assertSame('abc', (string) $second);
    }

    #[Test]
    #[DataProvider('provideCharAt')]
    public function charAt(string $value, int $offset, string $expected): void
    {
        $string = new ScriptString($value);

        $this->assertSame($expected, $string->charAt($offset));
        $this->assertSame($value, (string) $string);
    }

    public static function provideCharAt(): array
    {
        return [
            'first character' => ['abc', 0, 'a'],
            'middle character' => ['abc', 1, 'b'],
            'last character' => ['abc', 2, 'c'],
            'embedded null byte' => ["a\0b", 1, "\0"],
            'newline' => ["a\nb", 1, "\n"],
            'empty string' => ['', 0, ''],
            'negative offset' => ['abc', -1, ''],
            'negative offset equal to length' => ['abc', -3, ''],
            'negative offset beyond length' => ['abc', -4, ''],
            'offset equal to length' => ['abc', 3, ''],
            'offset beyond length' => ['abc', 100, ''],
        ];
    }

    #[Test]
    #[DataProvider('provideCharCodeAt')]
    public function charCodeAt(string $value, int $offset, int|float $expected): void
    {
        $result = new ScriptString($value)->charCodeAt($offset);

        if (is_float($expected) && is_nan($expected)) {
            $this->assertNan($result);
        } else {
            $this->assertSame($expected, $result);
        }
    }

    public static function provideCharCodeAt(): array
    {
        return [
            'first character' => ['abc', 0, 97],
            'middle character' => ['abc', 1, 98],
            'last character' => ['abc', 2, 99],
            'embedded null byte' => ["a\0b", 1, 0],
            'newline' => ["a\nb", 1, 10],
            'empty string' => ['', 0, NAN],
            'negative offset' => ['abc', -1, NAN],
            'negative offset equal to length' => ['abc', -3, NAN],
            'negative offset beyond length' => ['abc', -4, NAN],
            'offset equal to length' => ['abc', 3, NAN],
            'offset beyond length' => ['abc', 100, NAN],
        ];
    }
}
