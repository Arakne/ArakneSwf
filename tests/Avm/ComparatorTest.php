<?php

namespace Arakne\Tests\Swf\Avm;

use Arakne\Swf\Avm\Api\ScriptArray;
use Arakne\Swf\Avm\Api\ScriptObject;
use Arakne\Swf\Avm\Api\ScriptString;
use Arakne\Swf\Avm\Comparator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ComparatorTest extends TestCase
{
    #[Test]
    #[DataProvider('provideEquals')]
    public function equals(mixed $left, mixed $right, bool $expected): void
    {
        $this->assertSame($expected, Comparator::equals($left, $right));
        $this->assertSame($expected, Comparator::equals($right, $left), 'Equality must be symmetric');
    }

    public static function provideEquals(): array
    {
        $object = new ScriptObject(['answer' => 42]);
        $array = new ScriptArray(1, 2);
        $phpObject = new \stdClass();
        $closure = fn () => 42;

        return [
            'equal integers' => [42, 42, true],
            'different integers' => [42, 43, false],
            'equal negative integers' => [-42, -42, true],
            'integer and float' => [42, 42.0, true],
            'equal fractions' => [1.5, 1.5, true],
            'different fractions' => [1.5, 1.25, false],
            'integer and negative zero' => [0, -0.0, true],
            'floating signed zeros' => [0.0, -0.0, true],
            'positive infinities' => [INF, INF, true],
            'negative infinities' => [-INF, -INF, true],
            'opposite infinities' => [INF, -INF, false],
            'infinity and finite number' => [INF, 42, false],
            'two NaNs in Flash 7+' => [NAN, NAN, true],
            'NaN and number' => [NAN, 0, false],
            'NaN and infinity' => [NAN, INF, false],
            'NaN and boolean' => [NAN, true, false],
            'NaN and string' => [NAN, 'NaN', false],
            'empty strings' => ['', '', true],
            'equal strings' => ['hello', 'hello', true],
            'different strings' => ['hello', 'world', false],
            'case sensitive strings' => ['hello', 'Hello', false],
            'numeric strings stay strings' => ['01', '1', false],
            'exponent strings stay strings' => ['1e2', '100', false],
            'Unicode strings are not normalized' => ["\u{E9}", "e\u{301}", false],
            'null bytes remain significant' => ["a\0", 'a', false],
            'wrapped string and literal' => [new ScriptString('hello'), 'hello', true],
            'wrapped strings compare by value' => [new ScriptString('hello'), new ScriptString('hello'), true],
            'different wrapped strings' => [new ScriptString('hello'), new ScriptString('world'), false],
            'wrapped empty string' => [new ScriptString(''), '', true],
            'numeric string and number' => ['01', 1, true],
            'numeric string and negative zero' => ['-0', -0.0, true],
            'fractional string and number' => ['1.5', 1.5, true],
            'exponent string and number' => ['1e2', 100, true],
            'wrapped numeric string and number' => [new ScriptString('42'), 42, true],
            'nonnumeric string and zero' => ['hello', 0, false],
            'empty string and zero in AVM1' => ['', 0, false],
            'wrapped empty string and zero' => [new ScriptString(''), 0, false],
            'equal true values' => [true, true, true],
            'equal false values' => [false, false, true],
            'different booleans' => [true, false, false],
            'true and one' => [true, 1, true],
            'false and zero' => [false, 0, true],
            'false and negative zero' => [false, -0.0, true],
            'true and other nonzero number' => [true, 2, false],
            'true and numeric string' => [true, '1', true],
            'false and wrapped zero string' => [false, new ScriptString('0'), true],
            'true and word' => [true, 'true', false],
            'false and empty string' => [false, '', false],
            'nulls' => [null, null, true],
            'null and zero' => [null, 0, false],
            'null and boolean' => [null, false, false],
            'null and empty string' => [null, '', false],
            'null and wrapped empty string' => [null, new ScriptString(''), false],
            'same object' => [$object, $object, true],
            'distinct objects with equal properties' => [$object, new ScriptObject(['answer' => 42]), false],
            'same script array' => [$array, $array, true],
            'distinct script arrays' => [$array, new ScriptArray(1, 2), false],
            'same PHP object' => [$phpObject, $phpObject, true],
            'distinct PHP objects' => [$phpObject, new \stdClass(), false],
            'same closure' => [$closure, $closure, true],
            'distinct closures' => [$closure, fn () => 42, false],
            'distinct legacy PHP arrays' => [[1, 2], [1, 2], false],
            // Object/primitive comparisons currently reuse TypeUtils::toPrimitive.
            'object uses current toPrimitive' => [new ScriptObject(), '[object Object]', true],
            'script array uses current toPrimitive' => [$array, '1,2', true],
            'custom numeric toString uses current toPrimitive' => [new ScriptObject(['toString' => fn () => '42']), 42, true],
            'custom boolean toString uses current toPrimitive' => [new ScriptObject(['toString' => fn () => '1']), true, true],
        ];
    }

    #[Test]
    #[DataProvider('provideLessThan')]
    public function lessThanValue(mixed $left, mixed $right, ?bool $expected): void
    {
        $this->assertSame($expected, Comparator::lessThan($left, $right));
    }

    public static function provideLessThan(): array
    {
        return [
            'smaller integer' => [2, 3, true],
            'larger integer' => [3, 2, false],
            'equal integers' => [3, 3, false],
            'negative integers' => [-3, -2, true],
            'fractions' => [1.5, 2.5, true],
            'integer and equal float' => [2, 2.0, false],
            'positive and negative zero' => [0.0, -0.0, false],
            'negative and positive zero' => [-0.0, 0.0, false],
            'negative infinity and finite number' => [-INF, 0, true],
            'finite number and negative infinity' => [0, -INF, false],
            'finite number and infinity' => [0, INF, true],
            'infinity and finite number' => [INF, 0, false],
            'equal positive infinities' => [INF, INF, false],
            'equal negative infinities' => [-INF, -INF, false],
            'opposite infinities' => [-INF, INF, true],
            'false and true' => [false, true, true],
            'true and false' => [true, false, false],
            'true and number' => [true, 2, true],
            'number and true' => [0, true, true],
            'equal boolean and number' => [true, 1, false],
            'strings' => ['alpha', 'beta', true],
            'reversed strings' => ['beta', 'alpha', false],
            'equal strings' => ['alpha', 'alpha', false],
            'empty strings' => ['', '', false],
            'empty string and nonempty string' => ['', 'a', true],
            'nonempty string and empty string' => ['a', '', false],
            'case sensitive strings' => ['Z', 'a', true],
            'numeric strings compare lexically' => ['10', '2', true],
            'reversed numeric strings compare lexically' => ['2', '10', false],
            'string prefix' => ['a', 'aa', true],
            'reversed string prefix' => ['aa', 'a', false],
            'embedded null bytes' => ["a\0", 'aa', true],
            'wrapped strings compare by value' => [new ScriptString('10'), new ScriptString('2'), true],
            'wrapped string and literal' => [new ScriptString('10'), '2', true],
            'literal and wrapped string' => ['10', new ScriptString('2'), true],
            'wrapped empty string' => [new ScriptString(''), 'a', true],
            'numeric string and number' => ['2', 10, true],
            'number and numeric string' => [2, '10', true],
            'wrapped numeric string and number' => [new ScriptString('2'), 10, true],
            'number and wrapped numeric string' => [2, new ScriptString('10'), true],
            'boolean and numeric string' => [true, '2', true],
            'numeric string and boolean' => ['0', true, true],
            'NaN on left' => [NAN, 0, null],
            'NaN on right' => [0, NAN, null],
            'two NaNs' => [NAN, NAN, null],
            'NaN and infinity' => [NAN, INF, null],
            'nonnumeric string and number' => ['hello', 0, null],
            'number and nonnumeric string' => [0, 'hello', null],
            'empty string and number' => ['', 1, null],
            'number and empty string' => [1, '', null],
            'wrapped empty string and number' => [new ScriptString(''), 1, null],
            'null on left in SWF 7' => [null, 1, null],
            'null on right in SWF 7' => [1, null, null],
            'two nulls' => [null, null, null],
        ];
    }

    #[Test]
    public function equalsObjectsUsesIdentityWithoutConversion(): void
    {
        $toString = fn () => throw new \LogicException('Object identity must not invoke toString');
        $valueOf = fn () => throw new \LogicException('Object identity must not invoke valueOf');
        $object = new ScriptObject(['toString' => $toString, 'valueOf' => $valueOf]);
        $other = new ScriptObject(['toString' => $toString, 'valueOf' => $valueOf]);

        $this->assertTrue(Comparator::equals($object, $object));
        $this->assertFalse(Comparator::equals($object, $other));
        $this->assertFalse(Comparator::equals($other, $object));
    }

    #[Test]
    public function comparisonsDoNotCallUnimplementedValueOf(): void
    {
        $object = new ScriptObject(['valueOf' => fn () => throw new \LogicException('valueOf is not implemented in toPrimitive')]);

        $this->assertFalse(Comparator::equals($object, 42));
        $this->assertFalse(Comparator::equals(42, $object));
        $this->assertFalse(Comparator::lessThan($object, $object));
    }

    #[Test]
    public function lessThanUsesCurrentToPrimitiveInOperandOrder(): void
    {
        $calls = [];
        $left = new ScriptObject(['toString' => function () use (&$calls) {
            $calls[] = 'left';
            return '10';
        }]);
        $right = new ScriptObject(['toString' => function () use (&$calls) {
            $calls[] = 'right';
            return '2';
        }]);

        $this->assertTrue(Comparator::lessThan($left, $right));
        $this->assertSame(['left', 'right'], $calls);
    }
}
