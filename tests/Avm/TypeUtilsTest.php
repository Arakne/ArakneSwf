<?php

namespace Arakne\Tests\Swf\Avm;

use Arakne\Swf\Avm\Api\ScriptArray;
use Arakne\Swf\Avm\Api\ScriptObject;
use Arakne\Swf\Avm\Api\ScriptString;
use Arakne\Swf\Avm\TypeUtils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

use const INF;
use const NAN;

class TypeUtilsTest extends TestCase
{
    #[Test]
    #[TestWith([null])]
    #[TestWith([true])]
    #[TestWith([false])]
    #[TestWith([42])]
    #[TestWith([1.5])]
    #[TestWith(['foo'])]
    public function toPrimitiveShouldKeepPrimitiveValues(mixed $value)
    {
        $this->assertSame($value, TypeUtils::toPrimitive($value));
    }

    public static function provideToPrimitive(): array
    {
        return [
            'empty list' => [[], ''],
            'list' => [[1, 'a', true, 1.5], '1,a,true,1.5'],
            'nested list' => [[1, [2, 3]], '1,2,3'],
            'associative array' => [['a' => 1], '[object Object]'],
            'associative array with toString' => [['toString' => fn () => 'foo'], 'foo'],
            'object' => [new ScriptObject(), '[object Object]'],
            'object with class name' => [new ScriptObject(className: 'Foo'), '[object Foo]'],
            'array' => [new ScriptArray(1, 2), '1,2'],
            'wrapped string' => [new ScriptString('hello'), 'hello'],
            'wrapped empty string' => [new ScriptString(''), ''],
            'empty script array' => [new ScriptArray(), ''],
            'object with custom toString' => [new ScriptObject(['toString' => fn () => 'custom']), 'custom'],
            'plain PHP object' => [new \stdClass(), '[object Object]'],
            'non-list numeric keys' => [[2 => 'hello'], '[object Object]'],
            'PHP Stringable' => [new class implements \Stringable {
                public function __toString(): string
                {
                    return 'custom';
                }
            }, 'custom'],
        ];
    }

    #[Test]
    #[DataProvider('provideToPrimitive')]
    public function toPrimitive(mixed $value, string $expected)
    {
        $this->assertSame($expected, TypeUtils::toPrimitive($value));
    }

    public static function provideToString(): array
    {
        return [
            'null' => [null, 'null'],
            'true' => [true, 'true'],
            'false' => [false, 'false'],
            'integer' => [42, '42'],
            'negative integer' => [-42, '-42'],
            'float' => [1.5, '1.5'],
            'integer float' => [3.0, '3'],
            'NaN' => [NAN, 'NaN'],
            'infinity' => [INF, 'Infinity'],
            'negative infinity' => [-INF, '-Infinity'],
            'zero' => [0, '0'],
            'positive floating zero' => [0.0, '0'],
            'negative floating zero' => [-0.0, '0'],
            'string' => ['foo', 'foo'],
            'empty string' => ['', ''],
            'wrapped string' => [new ScriptString('hello'), 'hello'],
            'wrapped empty string' => [new ScriptString(''), ''],
            'wrapped zero string' => [new ScriptString('0'), '0'],
            'list' => [[1, 'a', 1.5], '1,a,1.5'],
            'list with booleans' => [[true, false], 'true,false'],
            'associative array' => [['a' => 1], '[object Object]'],
            'object' => [new ScriptObject(), '[object Object]'],
            'array' => [new ScriptArray(1, 2), '1,2'],
            'empty list' => [[], ''],
            'nested list' => [[1, [2, 3]], '1,2,3'],
            'empty script array' => [new ScriptArray(), ''],
            'object with custom toString' => [new ScriptObject(['toString' => fn () => 'custom']), 'custom'],
            'plain PHP object' => [new \stdClass(), '[object Object]'],
        ];
    }

    #[Test]
    #[DataProvider('provideToString')]
    public function toStringValue(mixed $value, string $expected)
    {
        $this->assertSame($expected, TypeUtils::toString($value));
    }

    public static function provideToNumeric(): array
    {
        return [
            'integer' => [42, 42],
            'float' => [1.5, 1.5],
            'infinity' => [INF, INF],
            'negative infinity' => [-INF, -INF],
            'true' => [true, 1],
            'false' => [false, 0],
            'integer string' => ['12', 12.0],
            'float string' => ['1.5', 1.5],
            'negative string' => ['-4', -4.0],
            'negative zero string' => ['-0', -0.0],
            'exponent string' => ['1e3', 1000.0],
            'numeric string with whitespace' => [" \t12\n", 12.0],
            'wrapped numeric string' => [new ScriptString('12'), 12.0],
            'wrapped fractional string' => [new ScriptString('-1.5'), -1.5],
            'single element list' => [[5], 5.0],
            'single element script array' => [ScriptArray::fromArray([5]), 5.0],
            'object with numeric toString' => [new ScriptObject(['toString' => fn () => '42']), 42.0],
        ];
    }

    #[Test]
    #[DataProvider('provideToNumeric')]
    public function toNumeric(mixed $value, int|float $expected)
    {
        $result = TypeUtils::toNumeric($value);
        $this->assertSame($expected, $result);

        if ($expected === 0.0) {
            $this->assertSame(fdiv(1.0, $expected), fdiv(1.0, $result));
        }
    }

    public static function provideToNumericNaN(): array
    {
        return [
            'null' => [null],
            'NaN' => [NAN],
            'non numeric string' => ['abc'],
            'empty string' => [''],
            'whitespace string' => [' '],
            'wrapped nonnumeric string' => [new ScriptString('abc')],
            'wrapped empty string' => [new ScriptString('')],
            'empty list' => [[]],
            'empty script array' => [new ScriptArray()],
            'associative array' => [['answer' => 42]],
            'plain PHP object' => [new \stdClass()],
            'partially numeric string' => ['12abc'],
            'list' => [[1, 2]],
            'object' => [new ScriptObject()],
        ];
    }

    #[Test]
    #[DataProvider('provideToNumericNaN')]
    public function toNumericNaN(mixed $value)
    {
        $this->assertNan(TypeUtils::toNumeric($value));
    }

    #[Test]
    #[DataProvider('provideToBoolean')]
    public function toBoolean(mixed $value, bool $expected): void
    {
        $this->assertSame($expected, TypeUtils::toBoolean($value));
    }

    public static function provideToBoolean(): array
    {
        return [
            'true' => [true, true],
            'false' => [false, false],
            'null' => [null, false],
            'zero' => [0, false],
            'positive integer' => [42, true],
            'negative integer' => [-42, true],
            'floating zero' => [0.0, false],
            'negative floating zero' => [-0.0, false],
            'positive fraction' => [0.5, true],
            'negative fraction' => [-0.5, true],
            'NaN' => [NAN, false],
            'infinity' => [INF, true],
            'negative infinity' => [-INF, true],
            'empty string' => ['', false],
            'zero string in SWF 7' => ['0', true],
            'nonnumeric string in SWF 7' => ['hello', true],
            'false string in SWF 7' => ['false', true],
            'whitespace string' => [' ', true],
            'null byte string' => ["\0", true],
            'wrapped empty string' => [new ScriptString(''), false],
            'wrapped zero string' => [new ScriptString('0'), true],
            'wrapped nonnumeric string' => [new ScriptString('hello'), true],
            'empty list' => [[], true],
            'nonempty list' => [[0], true],
            'associative array' => [['value' => false], true],
            'empty script array' => [new ScriptArray(), true],
            'nonempty script array' => [new ScriptArray(false, null), true],
            'script object' => [new ScriptObject(), true],
            'plain PHP object' => [new \stdClass(), true],
            'other Stringable objects remain truthy' => [new class implements \Stringable {
                public function __toString(): string
                {
                    return '';
                }
            }, true],
        ];
    }

    #[Test]
    #[DataProvider('provideToScript')]
    public function toScript(mixed $value, ?string $expectedClass, mixed $expected): void
    {
        $result = TypeUtils::toScript($value);

        if ($expectedClass === null) {
            $this->assertSame($expected, $result);
        } else {
            $this->assertInstanceOf($expectedClass, $result);

            if ($result instanceof ScriptString) {
                $this->assertSame($expected, (string) $result);
            } else {
                $this->assertSame($expected, $result->jsonSerialize());
            }
        }

        $this->assertSame($result, TypeUtils::toScript($result));
    }

    public static function provideToScript(): array
    {
        $string = new ScriptString('hello');
        $array = new ScriptArray(1, 2);
        $object = new ScriptObject(['answer' => 42]);
        $phpObject = new \stdClass();

        return [
            'null' => [null, null, null],
            'true' => [true, null, true],
            'false' => [false, null, false],
            'integer' => [42, null, 42],
            'zero' => [0, null, 0],
            'float' => [1.5, null, 1.5],
            'string' => ['hello', ScriptString::class, 'hello'],
            'empty string' => ['', ScriptString::class, ''],
            'zero string' => ['0', ScriptString::class, '0'],
            'empty list' => [[], ScriptArray::class, []],
            'list' => [[1, 'two', false, null], ScriptArray::class, [1, 'two', false, null]],
            'single integer list is not an array length' => [[5], ScriptArray::class, [5]],
            'associative array' => [['answer' => 42], ScriptObject::class, ['answer' => 42]],
            'sparse numeric keys' => [[2 => 'two', 5 => 'five'], ScriptObject::class, [2 => 'two', 5 => 'five']],
            'wrapped string preserves identity' => [$string, null, $string],
            'script array preserves identity' => [$array, null, $array],
            'script object preserves identity' => [$object, null, $object],
            'plain PHP object preserves identity' => [$phpObject, null, $phpObject],
        ];
    }

    #[Test]
    #[DataProvider('provideToPhp')]
    public function toPhp(mixed $value, mixed $expected, bool $convertScriptObjectToArray = false): void
    {
        $this->assertSame($expected, TypeUtils::toPhp($value, $convertScriptObjectToArray));
    }

    public static function provideToPhp(): array
    {
        $object = new ScriptObject(['name' => new ScriptString('hello')]);
        $phpObject = new \stdClass();
        $computed = new ScriptObject(['answer' => 42]);
        $computed->addProperty('label', fn () => new ScriptString('computed'));
        $arrayWithProperty = new ScriptArray(1, 2);
        $arrayWithProperty['label'] = new ScriptString('hello');

        return [
            'null' => [null, null],
            'true' => [true, true],
            'false' => [false, false],
            'integer' => [42, 42],
            'float' => [1.5, 1.5],
            'PHP string' => ['hello', 'hello'],
            'wrapped string' => [new ScriptString('hello'), 'hello'],
            'wrapped empty string' => [new ScriptString(''), ''],
            'wrapped zero string' => [new ScriptString('0'), '0'],
            'empty PHP array' => [[], []],
            'empty script array' => [new ScriptArray(), []],
            'script array' => [new ScriptArray(new ScriptString('hello'), 42), ['hello', 42]],
            'script array with conversion enabled' => [new ScriptArray(new ScriptString('hello'), 42), ['hello', 42], true],
            'script array properties retain their keys' => [$arrayWithProperty, [1, 2, 'label' => 'hello']],
            'nested arrays' => [[new ScriptArray(new ScriptString('hello')), ['label' => new ScriptString('world')]], [['hello'], ['label' => 'world']]],
            'sparse keys are preserved' => [[2 => new ScriptString('two'), 5 => new ScriptString('five')], [2 => 'two', 5 => 'five']],
            'script object remains an object by default' => [$object, $object],
            'script object converts when enabled' => [$object, ['name' => 'hello'], true],
            'empty script object converts when enabled' => [new ScriptObject(), [], true],
            'computed properties convert when enabled' => [$computed, ['answer' => 42, 'label' => 'computed'], true],
            'object inside a list remains an object by default' => [[$object], [$object]],
            'object inside a script array remains an object by default' => [new ScriptArray($object), [$object]],
            'plain PHP object preserves identity' => [$phpObject, $phpObject],
            'conversion flag does not affect plain PHP objects' => [$phpObject, $phpObject, true],
            'conversion flag reaches objects inside a PHP array' => [[$object], [['name' => 'hello']], true],
            'conversion flag reaches objects inside a script array' => [new ScriptArray($object), [['name' => 'hello']], true],
            'conversion flag reaches nested script objects' => [new ScriptObject(['child' => $object]), ['child' => ['name' => 'hello']], true],
        ];
    }

    #[Test]
    public function toPhpDoesNotMutateSource(): void
    {
        $string = new ScriptString('hello');
        $array = new ScriptArray($string, 42);
        $object = new ScriptObject(['label' => $string, 'items' => $array]);

        $this->assertSame(['label' => 'hello', 'items' => ['hello', 42]], TypeUtils::toPhp($object, true));
        $this->assertSame($string, $object['label']);
        $this->assertSame($array, $object['items']);
        $this->assertSame($string, $array[0]);
        $this->assertSame('hello', (string) $string);
    }

    #[Test]
    #[DataProvider('provideSpecialNumbers')]
    public function conversionsPreserveSpecialNumbers(string $conversion, float $value): void
    {
        $result = TypeUtils::$conversion($value);
        $this->assertIsFloat($result);

        if (is_nan($value)) {
            $this->assertNan($result);
        } else {
            $this->assertSame($value, $result);
        }

        if ($value === 0.0) {
            $this->assertSame(fdiv(1.0, $value), fdiv(1.0, $result));
        }
    }

    public static function provideSpecialNumbers(): array
    {
        $cases = [];

        foreach (['toPrimitive', 'toNumeric', 'toScript', 'toPhp'] as $conversion) {
            foreach (['NaN' => NAN, 'infinity' => INF, 'negative infinity' => -INF, 'zero' => 0.0, 'negative zero' => -0.0] as $name => $value) {
                $cases[$conversion.' '.$name] = [$conversion, $value];
            }
        }

        return $cases;
    }
}
