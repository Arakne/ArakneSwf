<?php

namespace Arakne\Tests\Swf\Avm;

use Arakne\Swf\Avm\Api\ScriptArray;
use Arakne\Swf\Avm\Api\ScriptFunction;
use Arakne\Swf\Avm\Api\ScriptObject;
use Arakne\Swf\Avm\Api\ScriptString;
use Arakne\Swf\Avm\Internal\UnknownObject;
use Arakne\Swf\Avm\Processor;
use Arakne\Swf\Avm\State;
use Arakne\Swf\Avm\TypeUtils;
use Arakne\Swf\Parser\Structure\Action\ActionRecord;
use Arakne\Swf\Parser\Structure\Action\Opcode;
use Arakne\Swf\Parser\Structure\Action\Type;
use Arakne\Swf\Parser\Structure\Action\Value;
use Arakne\Swf\Parser\Structure\Tag\DoInitActionTag;
use Arakne\Swf\SwfFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function assert;
use function iterator_to_array;

class ProcessorTest extends TestCase
{
    #[Test]
    public function functionCall()
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/func_call.swf');
        $state = new State();
        $processor = new Processor();

        $callingArgs = [];
        $state->functions['myFunction'] = function (string|ScriptString $v, int $o) use(&$callingArgs) {
            $callingArgs = func_get_args();
            return crc32($v) % $o;
        };

        foreach ($swf->tags(12) as $tag) {
            $processor->run($tag->actions, $state);
        }

        $this->assertSame(['foo', 123], TypeUtils::toPhp($callingArgs));
        $this->assertSame(23, $state->variables['ret']);
    }

    #[Test]
    public function functionCallDisabled()
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/func_call.swf');
        $state = new State();
        $processor = new Processor(allowFunctionCall: false);

        $callingArgs = [];
        $state->functions['myFunction'] = function (string $v, int $o) use(&$callingArgs) {
            $callingArgs = func_get_args();
            return crc32($v) % $o;
        };

        foreach ($swf->tags(12) as $tag) {
            $processor->run($tag->actions, $state);
        }

        $this->assertSame([], $callingArgs);
        $this->assertNull($state->variables['ret']);
    }

    #[Test]
    public function functionCallInvalidFunction()
    {
        $this->expectExceptionMessage('Unknown function: myFunction');

        $swf = new SwfFile(__DIR__.'/../Fixtures/func_call.swf');
        $state = new State();
        $processor = new Processor();

        foreach ($swf->tags(12) as $tag) {
            $processor->run($tag->actions, $state);
        }
    }

    #[Test]
    public function undefinedElements()
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/undefined.swf');
        $processor = new Processor();
        $state = new State();

        foreach ($swf->tags(12) as $tag) {
            $processor->run($tag->actions, $state);
        }

        $this->assertCount(7, $state->variables);
        $this->assertNull($state->variables['not_exists']);
        $this->assertNull($state->variables['get_member']);
        $this->assertNull($state->variables['get_member2']);
        $this->assertNull($state->variables['get_member3']);
        $this->assertNull($state->variables['get_member4']);
        $this->assertNull($state->variables['ret']);
        $this->assertEquals(new ScriptObject(), $state->variables['o']);
    }

    #[Test]
    public function methodCallSuccess()
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/methods.swf');
        $processor = new Processor();
        $state = new State();
        $obj = new class {
            public $args;

            public function method(string $a, int $b): int
            {
                $this->args = func_get_args();
                return crc32($a) % $b;
            }
        };
        $state->variables['myObject'] = $obj;

        foreach ($swf->tags(12) as $tag) {
            $processor->run($tag->actions, $state);
        }

        $this->assertSame(['foo', 123], $obj->args);
        $this->assertSame(23, $state->variables['ret']);
    }

    #[Test]
    public function methodCallScriptObjectSuccess()
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/methods.swf');
        $processor = new Processor();
        $state = new State();
        $obj = new ScriptObject();
        $obj->method = (function (string $a, int $b) {
            $this->args = func_get_args();
            return crc32($a) % $b;
        })->bindTo($obj);
        $state->variables['myObject'] = $obj;

        foreach ($swf->tags(12) as $tag) {
            $processor->run($tag->actions, $state);
        }

        $this->assertSame(['foo', 123], $obj->args);
        $this->assertSame(23, $state->variables['ret']);
    }

    #[Test]
    public function methodCallScriptObjectPropertyNotCallable()
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/methods.swf');
        $processor = new Processor();
        $state = new State();
        $obj = new ScriptObject();
        $obj->method = false;
        $state->variables['myObject'] = $obj;

        foreach ($swf->tags(12) as $tag) {
            $processor->run($tag->actions, $state);
        }

        $this->assertNull($state->variables['ret']);
    }

    #[Test]
    public function methodCallNotObject()
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/methods.swf');
        $processor = new Processor();
        $state = new State();
        $state->variables['myObject'] = false;

        foreach ($swf->tags(12) as $tag) {
            $processor->run($tag->actions, $state);
        }

        $this->assertNull($state->variables['ret']);
    }

    #[Test]
    public function methodCallDisabled()
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/methods.swf');
        $processor = new Processor(allowFunctionCall: false);
        $state = new State();
        $obj = new class {
            public $args;

            public function method(string $a, int $b): int
            {
                $this->args = func_get_args();
                return crc32($a) % $b;
            }
        };
        $state->variables['myObject'] = $obj;

        foreach ($swf->tags(12) as $tag) {
            $processor->run($tag->actions, $state);
        }

        $this->assertNull($obj->args);
        $this->assertNull($state->variables['ret']);
    }

    #[Test]
    public function array()
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/array.swf');
        $processor = new Processor();
        $state = new State();

        foreach ($swf->tags(12) as $tag) {
            $processor->run($tag->actions, $state);
        }

        $arr5 = new ScriptArray();
        $arr5[0] = 1;

        $this->assertEquals([
            'arr1' => new ScriptArray(),
            'arr1_length' => 0,
            'arr2' => new ScriptArray(null, null, null, null, null),
            'arr2_length' => 5,
            'arr3' => new ScriptArray(1, 2, 3),
            'arr3_length' => 3,
            'arr4' => new ScriptArray(1, 2, 3, null, null, null, null, null, null, null),
            'arr4_length' => 10,
            'arr5' => $arr5,
            'arr5_length' => 1,
            'arr6' => new ScriptArray(41, 42, 43),
            'arr6_length' => 3,
        ], $state->variables);
    }

    #[Test]
    public function inlineArrayGetMember()
    {
        $state = new State();
        $processor = new Processor();

        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::String, 'arr')]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::String, 'foo'), new Value(Type::String, 'bar'), new Value(Type::Integer, 2)]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionInitArray, 0, null));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionSetVariable, 0, null)); // arr = ['foo', 'bar']
        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::String, 'val')]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::String, 'arr')]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionGetVariable, 0, null));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::Integer, 1)]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionGetMember, 0, null));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionSetVariable, 0, null)); // val = arr[1]

        $this->assertInstanceOf(ScriptArray::class, $state->variables['arr']);
        $this->assertSame(['bar', 'foo'], iterator_to_array($state->variables['arr']));
        $this->assertInstanceOf(ScriptString::class, $state->variables['val']);
        $this->assertSame('foo', (string) $state->variables['val']);
    }

    #[Test]
    public function newObjectClassNotFound()
    {
        $state = new State();
        $processor = new Processor();

        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::Integer, 0), new Value(Type::String, 'NotExists')]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionNewObject, 0, null));

        $this->assertInstanceOf(UnknownObject::class, $state->stack[0]);
        $this->assertSame('NotExists', $state->stack[0]->name);
    }

    #[Test]
    public function opcodeNotSupported()
    {
        $this->expectExceptionMessage('Unknown action: ActionPreviousFrame {"size":1,"offset":0,"opcode":5,"length":0,"data":null} Stack: []');
        $state = new State();
        $processor = new Processor();

        $processor->execute($state, new ActionRecord(0, Opcode::ActionPreviousFrame, 0, null));
    }

    public static function provideAdd(): array
    {
        return [
            'integers' => [new Value(Type::Integer, 3), new Value(Type::Integer, 4), 7],
            'float and integer' => [new Value(Type::Double, 1.5), new Value(Type::Integer, 2), 3.5],
            'numeric strings' => [new Value(Type::String, '3'), new Value(Type::String, '4.5'), 7.5],
            'non numeric string' => [new Value(Type::String, 'abc'), new Value(Type::Integer, 5), 5.0],
            'boolean and null' => [new Value(Type::Boolean, true), new Value(Type::Null, null), 1.0],
        ];
    }

    #[Test]
    #[DataProvider('provideAdd')]
    public function add(Value $a, Value $b, mixed $expected)
    {
        $state = new State();
        $processor = new Processor();

        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [$a, $b]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionAdd, 0, null));

        $this->assertSame([$expected], $state->stack);
    }

    public static function provideAdd2(): array
    {
        return [
            'integers' => [new Value(Type::Integer, 3), new Value(Type::Integer, 4), 7],
            'float and integer' => [new Value(Type::Double, 1.5), new Value(Type::Integer, 2), 3.5],
            'strings' => [new Value(Type::String, 'foo'), new Value(Type::String, 'bar'), 'foobar'],
            'numeric string and number' => [new Value(Type::String, '3'), new Value(Type::Integer, 4), '34'],
            'number and numeric string' => [new Value(Type::Integer, 4), new Value(Type::String, '3'), '43'],
            'float and string' => [new Value(Type::Double, 1.5), new Value(Type::String, 'x'), '1.5x'],
            'boolean and number' => [new Value(Type::Boolean, true), new Value(Type::Integer, 1), 2],
            'null and string' => [new Value(Type::Null, null), new Value(Type::String, 'a'), 'nulla'],
            'boolean and string' => [new Value(Type::Boolean, true), new Value(Type::String, 'a'), 'truea'],
        ];
    }

    #[Test]
    #[DataProvider('provideAdd2')]
    public function add2(Value $a, Value $b, mixed $expected)
    {
        $state = new State();
        $processor = new Processor();

        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [$a, $b]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionAdd2, 0, null));

        $this->assertSame([$expected], $state->stack);
    }

    public static function provideAdd2NaN(): array
    {
        return [
            'null and number' => [new Value(Type::Null, null), new Value(Type::Integer, 1)],
            'number and null' => [new Value(Type::Integer, 1), new Value(Type::Null, null)],
        ];
    }

    #[Test]
    #[DataProvider('provideAdd2NaN')]
    public function add2NaN(Value $a, Value $b)
    {
        $state = new State();
        $processor = new Processor();

        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [$a, $b]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionAdd2, 0, null));

        $this->assertCount(1, $state->stack);
        $this->assertNan($state->stack[0]);
    }

    #[Test]
    public function add2WithObject()
    {
        $state = new State();
        $processor = new Processor();

        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::Integer, 0)]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionInitObject, 0, null));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::Integer, 1)]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionAdd2, 0, null)); // {} + 1

        $this->assertSame(['[object Object]1'], $state->stack);
    }

    #[Test]
    public function add2WithInlineArray()
    {
        $state = new State();
        $processor = new Processor();

        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::Integer, 2), new Value(Type::Integer, 1), new Value(Type::Integer, 2)]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionInitArray, 0, null));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::Integer, 3), new Value(Type::Integer, 1)]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionInitArray, 0, null));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionAdd2, 0, null)); // [1, 2] + [3]

        $this->assertSame(['1,23'], $state->stack);
    }

    #[Test]
    public function add2WithScriptArray()
    {
        $state = new State();
        $processor = new Processor();

        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::Integer, 3), new Value(Type::Integer, 2), new Value(Type::Integer, 1), new Value(Type::Integer, 3), new Value(Type::String, 'Array')]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionNewObject, 0, null));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::String, '')]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionAdd2, 0, null)); // new Array(1, 2, 3) + ''

        $this->assertSame(['1,2,3'], $state->stack);
    }

    #[Test]
    public function add2WithCustomToString()
    {
        $state = new State();
        $processor = new Processor();
        $state->variables['obj'] = new ScriptObject(['toString' => fn () => 'foo']);

        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::String, 'obj')]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionGetVariable, 0, null));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::String, '!')]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionAdd2, 0, null)); // obj + '!'

        $this->assertSame(['foo!'], $state->stack);
    }

    public static function provideStringAdd(): array
    {
        return [
            'strings' => [new Value(Type::String, 'foo'), new Value(Type::String, 'bar'), 'foobar'],
            'integer and string' => [new Value(Type::Integer, 12), new Value(Type::String, 'a'), '12a'],
            'string and float' => [new Value(Type::String, 'x'), new Value(Type::Double, 1.5), 'x1.5'],
            'integers' => [new Value(Type::Integer, 3), new Value(Type::Integer, 4), '34'],
            'booleans' => [new Value(Type::Boolean, true), new Value(Type::Boolean, false), 'truefalse'],
        ];
    }

    #[Test]
    #[DataProvider('provideStringAdd')]
    public function stringAdd(Value $a, Value $b, string $expected)
    {
        $state = new State();
        $processor = new Processor();

        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [$a, $b]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionStringAdd, 0, null));

        $this->assertSame([$expected], $state->stack);
    }

    #[Test]
    public function stringAddWithObjectAndArray()
    {
        $state = new State();
        $processor = new Processor();

        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::Integer, 0)]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionInitObject, 0, null));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::Integer, 2), new Value(Type::Integer, 1), new Value(Type::Integer, 2)]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionInitArray, 0, null));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionStringAdd, 0, null)); // {} add [1, 2]

        $this->assertSame(['[object Object]1,2'], $state->stack);
    }

    public static function provideSubtract(): array
    {
        return [
            'integers' => [new Value(Type::Integer, 10), new Value(Type::Integer, 3), 7],
            'operand order' => [new Value(Type::Integer, 3), new Value(Type::Integer, 10), -7],
            'float and integer' => [new Value(Type::Double, 3.5), new Value(Type::Integer, 1), 2.5],
            'numeric strings' => [new Value(Type::String, '10'), new Value(Type::String, '4.5'), 5.5],
            'numeric string and integer' => [new Value(Type::String, '10'), new Value(Type::Integer, 3), 7.0],
            'boolean and integer' => [new Value(Type::Boolean, true), new Value(Type::Integer, 1), 0],
        ];
    }

    #[Test]
    #[DataProvider('provideSubtract')]
    public function subtract(Value $a, Value $b, mixed $expected)
    {
        $state = new State();
        $processor = new Processor();

        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [$a, $b]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionSubtract, 0, null));

        $this->assertSame([$expected], $state->stack);
    }

    public static function provideSubtractNaN(): array
    {
        return [
            'non numeric string' => [new Value(Type::String, 'abc'), new Value(Type::Integer, 5)],
            'integer and non numeric string' => [new Value(Type::Integer, 5), new Value(Type::String, 'abc')],
            'null and integer' => [new Value(Type::Null, null), new Value(Type::Integer, 1)],
        ];
    }

    #[Test]
    #[DataProvider('provideSubtractNaN')]
    public function subtractNaN(Value $a, Value $b)
    {
        $state = new State();
        $processor = new Processor();

        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [$a, $b]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionSubtract, 0, null));

        $this->assertCount(1, $state->stack);
        $this->assertNan($state->stack[0]);
    }

    #[Test]
    public function subtractWithInlineArray()
    {
        $state = new State();
        $processor = new Processor();

        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::Integer, 5), new Value(Type::Integer, 1)]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionInitArray, 0, null));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::Integer, 1)]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionSubtract, 0, null)); // [5] - 1

        $this->assertSame([4.0], $state->stack);
    }

    #[Test]
    public function subtractWithCustomToString()
    {
        $state = new State();
        $processor = new Processor();
        $state->variables['obj'] = new ScriptObject(['toString' => fn () => '10']);

        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::String, 'obj')]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionGetVariable, 0, null));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionPush, 0, [new Value(Type::Integer, 3)]));
        $processor->execute($state, new ActionRecord(0, Opcode::ActionSubtract, 0, null)); // obj - 3

        $this->assertSame([7.0], $state->stack);
    }

    #[Test]
    public function add2FromSwf()
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/add2.swf');
        $processor = new Processor();
        $state = new State();

        foreach ($swf->tags(12) as $tag) {
            $processor->run($tag->actions, $state);
        }

        $variables = TypeUtils::toPhp($state->variables);

        $this->assertSame(7, $variables['integers']);
        $this->assertSame(3.5, $variables['float_and_integer']);
        $this->assertSame('foobar', $variables['strings']);
        $this->assertSame('34', $variables['numeric_string_and_number']);
        $this->assertSame('43', $variables['number_and_numeric_string']);
        $this->assertSame('1.5x', $variables['float_and_string']);
        $this->assertSame(2, $variables['boolean_and_number']);
        $this->assertNan($variables['null_and_number']);
        $this->assertSame('nulla', $variables['null_and_string']);
        $this->assertSame('truea', $variables['boolean_and_string']);
        $this->assertSame('33', $variables['chained']);
        $this->assertSame('[object Object]1', $variables['object_and_number']);
        $this->assertSame('1,23', $variables['inline_arrays']);
        $this->assertSame('1,2,3', $variables['array_and_string']);
    }

    #[Test]
    public function addAndStringAddFromSwf4()
    {
        // SWF 4 compiler push all literals as strings, and use ActionAdd for "+" and ActionStringAdd for "&"
        $swf = new SwfFile(__DIR__.'/../Fixtures/swf4_add.swf');
        $processor = new Processor();
        $state = new State();

        foreach ($swf->tags(12) as $tag) {
            $processor->run($tag->actions, $state);
        }

        $this->assertSame([
            'add_integers' => 7.0,
            'add_float_and_integer' => 3.5,
            'add_numeric_strings' => 7.5,
            'add_non_numeric_string' => 5.0,
            'string_add_strings' => 'foobar',
            'string_add_integers' => '34',
            'string_add_float' => 'x1.5',
        ], TypeUtils::toPhp($state->variables));
    }

    #[Test]
    public function subtractFromSwf()
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/subtract.swf');
        $processor = new Processor();
        $state = new State();

        foreach ($swf->tags(12) as $tag) {
            $processor->run($tag->actions, $state);
        }

        $this->assertSame(7, $state->variables['integers']);
        $this->assertSame(-7, $state->variables['operand_order']);
        $this->assertSame(2.5, $state->variables['float_and_integer']);
        $this->assertSame(5.5, $state->variables['numeric_strings']);
        $this->assertSame(7.0, $state->variables['numeric_string_and_integer']);
        $this->assertNan($state->variables['non_numeric_string']);
        $this->assertSame(0, $state->variables['boolean_and_integer']);
        $this->assertNan($state->variables['null_and_integer']);
        $this->assertSame(5, $state->variables['chained']);
        $this->assertSame(9.0, $state->variables['concat_then_subtract']);
        $this->assertSame(4.0, $state->variables['array_and_integer']);
        $this->assertNan($state->variables['object_and_integer']);
    }

    #[Test]
    #[DataProvider('provideIfConditions')]
    public function ifFromSwf(mixed $condition, bool $expected): void
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/if.swf');
        $processor = new Processor();
        $state = new State();
        $state->variables['condition'] = $condition;
        $state->stack = ['preserved'];

        foreach ($swf->tags(12) as $tag) {
            $processor->run($tag->actions, $state);
        }

        $this->assertSame($expected ? 1 : 0, $state->variables['optional']);
        $this->assertSame($expected ? 11 : 22, $state->variables['result']);
        $this->assertSame(33, $state->variables['after_if']);
        $this->assertSame(['preserved'], $state->stack);
    }

    public static function provideIfConditions(): array
    {
        return [
            'true' => [true, true],
            'false' => [false, false],
            'zero' => [0, false],
            'positive number' => [42, true],
            'negative number' => [-1, true],
            'empty string' => ['', false],
            'zero string in SWF 7' => ['0', true],
            'null' => [null, false],
            'object' => [new ScriptObject(), true],
        ];
    }

    #[Test]
    #[DataProvider('provideJumpIterations')]
    public function jumpFromSwf(int $iterations, int $expectedTotal): void
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/jump.swf');
        $processor = new Processor();
        $state = new State();
        $state->variables['iterations'] = $iterations;
        $state->stack = ['preserved'];

        foreach ($swf->tags(12) as $tag) {
            $processor->run($tag->actions, $state);
        }

        $this->assertSame($iterations, $state->variables['index']);
        $this->assertSame($expectedTotal, $state->variables['total']);
        $this->assertSame(99, $state->variables['after_loop']);
        $this->assertSame(['preserved'], $state->stack);
    }

    public static function provideJumpIterations(): array
    {
        return [
            'skip loop' => [0, 0],
            'one iteration' => [1, 10],
            'only then branches' => [2, 20],
            'forward and backward jumps' => [5, 29],
        ];
    }

    #[Test]
    #[DataProvider('provideBackwardIfIterations')]
    public function backwardIfFromSwf(int $iterations, int $expectedCount, int $expectedTotal): void
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/if_backward.swf');
        $processor = new Processor();
        $state = new State();
        $state->variables['iterations'] = $iterations;
        $state->stack = ['preserved'];

        foreach ($swf->tags(12) as $tag) {
            $processor->run($tag->actions, $state);
        }

        $this->assertSame($expectedCount, $state->variables['count']);
        $this->assertSame($expectedTotal, $state->variables['total']);
        $this->assertSame(77, $state->variables['after_loop']);
        $this->assertSame(['preserved'], $state->stack);
    }

    public static function provideBackwardIfIterations(): array
    {
        return [
            'body runs before first condition' => [0, 1, 1],
            'condition is false after first iteration' => [1, 1, 1],
            'negative branch offset repeats body' => [4, 4, 10],
        ];
    }

    #[Test]
    #[DataProvider('provideEquals2')]
    public function equals2(mixed $a, mixed $b, bool $expected): void
    {
        foreach ([[$a, $b], [$b, $a]] as [$left, $right]) {
            $state = new State();
            $state->stack = ['preserved', $left, $right];

            new Processor()->execute($state, new ActionRecord(0, Opcode::ActionEquals2, 0, null));

            $this->assertSame(['preserved', $expected], $state->stack);
        }
    }

    public static function provideEquals2(): array
    {
        $object = new ScriptObject(['value' => 42]);
        $array = new ScriptArray(1, 2);

        return [
            'equal integers' => [42, 42, true],
            'different integers' => [42, 43, false],
            'integer and float' => [42, 42.0, true],
            'signed zero' => [0, -0.0, true],
            'infinities' => [INF, INF, true],
            'opposite infinities' => [INF, -INF, false],
            'NaNs in Flash 7+' => [NAN, NAN, true],
            'NaN and number' => [NAN, 0, false],
            'NaN and string' => [NAN, 'NaN', false],
            'equal strings' => ['hello', 'hello', true],
            'case sensitive strings' => ['hello', 'Hello', false],
            'numeric strings stay strings' => ['01', '1', false],
            'exponent strings stay strings' => ['1e2', '100', false],
            'numeric string and number' => ['01', 1, true],
            'exponent string and number' => ['1e2', 100, true],
            'non numeric string and zero' => ['hello', 0, false],
            'empty string and zero in AVM1' => ['', 0, false],
            'equal booleans' => [true, true, true],
            'different booleans' => [false, true, false],
            'boolean and number' => [true, 1, true],
            'boolean and other nonzero number' => [true, 2, false],
            'boolean and numeric string' => [false, '0', true],
            'boolean and word' => [true, 'true', false],
            'null and undefined representation' => [null, null, true],
            'null and zero' => [null, 0, false],
            'null and boolean' => [null, false, false],
            'null and string' => [null, '', false],
            'same object' => [$object, $object, true],
            'distinct objects with equal properties' => [$object, new ScriptObject(['value' => 42]), false],
            'same script array' => [$array, $array, true],
            'distinct script arrays' => [$array, new ScriptArray(1, 2), false],
            'distinct inline arrays' => [[1, 2], [1, 2], false],
            'object uses current toPrimitive' => [new ScriptObject(), '[object Object]', true],
            'custom toString uses current toPrimitive' => [new ScriptObject(['toString' => fn () => '42']), 42, true],
            'wrapped string and literal' => [new ScriptString('hello'), 'hello', true],
            'wrapped strings compare by value' => [new ScriptString('hello'), new ScriptString('hello'), true],
            'wrapped numeric string' => [new ScriptString('42'), 42, true],
        ];
    }

    #[Test]
    public function equals2ObjectsDoNotCallValueOf(): void
    {
        $valueOf = fn () => throw new \LogicException('Object identity must not call valueOf');
        $object = new ScriptObject(['valueOf' => $valueOf]);

        $this->equals2($object, $object, true);
        $this->equals2($object, new ScriptObject(['valueOf' => $valueOf]), false);
    }

    #[Test]
    public function equals2DoesNotCallValueOf(): void
    {
        $object = new ScriptObject(['valueOf' => fn () => throw new \LogicException('valueOf is not implemented')]);

        $this->equals2($object, 42, false);
        $this->equals2($object, '42', false);
    }

    #[Test]
    #[DataProvider('provideBitShifts')]
    public function bitShifts(Opcode $opcode, int $value, int $shift, int $expected): void
    {
        $state = new State();
        $state->stack = ['preserved', $value, $shift];

        new Processor()->execute($state, new ActionRecord(0, $opcode, 0, null));

        $this->assertSame(['preserved', $expected], $state->stack);
    }

    public static function provideBitShifts(): array
    {
        return [
            'left shift sign bit' => [Opcode::ActionBitLShift, 1, 31, -2147483648],
            'left shift overflow' => [Opcode::ActionBitLShift, 0x40000000, 2, 0],
            'left shift negative value' => [Opcode::ActionBitLShift, -1, 16, -65536],
            'left shift wraps count' => [Opcode::ActionBitLShift, 1, 32, 1],
            'left shift negative count' => [Opcode::ActionBitLShift, 1, -1, -2147483648],
            'signed right shift' => [Opcode::ActionBitRShift, -2147483648, 1, -1073741824],
            'signed right shift coerces value' => [Opcode::ActionBitRShift, 0xFFFFFFFF, 16, -1],
            'signed right shift wraps count' => [Opcode::ActionBitRShift, -2, 33, -1],
            'unsigned right shift negative value' => [Opcode::ActionBitURShift, -1, 1, 2147483647],
            'unsigned right shift sign bit' => [Opcode::ActionBitURShift, -2147483648, 31, 1],
            'unsigned right shift coerces value' => [Opcode::ActionBitURShift, 0x100000002, 1, 1],
            'unsigned right shift wraps count' => [Opcode::ActionBitURShift, -1, 33, 2147483647],
            'zero left shift coerces value' => [Opcode::ActionBitLShift, 0x100000001, 0, 1],
            'zero signed right shift coerces value' => [Opcode::ActionBitRShift, 0xFFFFFFFF, 0, -1],
            'zero unsigned right shift coerces value' => [Opcode::ActionBitURShift, 0x100000001, 0, 1],
        ];
    }

    #[Test]
    #[DataProvider('provideBitwiseOperationsFromSwf')]
    public function bitwiseOperationsFromSwf(string $resultName, mixed $left, mixed $right, int $expected): void
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/bitwise.swf');
        $processor = new Processor();
        $state = new State();
        $state->variables['left'] = $left;
        $state->variables['right'] = $right;
        $state->stack = ['preserved'];

        foreach ($swf->tags(12) as $tag) {
            $processor->run($tag->actions, $state);
        }

        $this->assertSame($expected, $state->variables[$resultName]);
        $this->assertSame(99, $state->variables['after_operations']);
        $this->assertSame(['preserved'], $state->stack);
    }

    public static function provideBitwiseOperationsFromSwf(): array
    {
        $cases = [
            'and overlapping bits' => ['bit_and', 0x35, 0x0F, 5],
            'and disjoint bits' => ['bit_and', 0x55, 0xAA, 0],
            'and negative value' => ['bit_and', -1, 0xFF, 255],
            'and numeric strings' => ['bit_and', '53', '15', 5],
            'and truncates fractions' => ['bit_and', 5.9, 3.2, 1],
            'and sign bit' => ['bit_and', 0xFFFFFFFF, 0xFFFFFFFF, -1],
            'and wraps to 32 bits' => ['bit_and', 0x100000001, -1, 1],
            'or disjoint bits' => ['bit_or', 0x50, 0x0F, 95],
            'or overlapping bits' => ['bit_or', 0x35, 0x0F, 63],
            'or negative value' => ['bit_or', -16, 5, -11],
            'or zero' => ['bit_or', 0, 0, 0],
            'or boolean' => ['bit_or', true, 2, 3],
            'or sign bit' => ['bit_or', 0x80000000, 0, -2147483648],
            'or wraps to 32 bits' => ['bit_or', 0x100000000, 1, 1],
            'xor overlapping bits' => ['bit_xor', 0x35, 0x0F, 58],
            'xor same value' => ['bit_xor', 0x12345678, 0x12345678, 0],
            'xor complements bits' => ['bit_xor', -1, 0x0F, -16],
            'xor zero' => ['bit_xor', 42, 0, 42],
            'xor null' => ['bit_xor', null, 42, 42],
            'xor sign bit' => ['bit_xor', 0xFFFFFFFF, 0, -1],
            'xor wraps to 32 bits' => ['bit_xor', 0x100000001, 1, 0],
        ];

        $shiftResults = [
            Opcode::ActionBitLShift->value => 'left_shift',
            Opcode::ActionBitRShift->value => 'right_shift',
            Opcode::ActionBitURShift->value => 'unsigned_right_shift',
        ];

        foreach (self::provideBitShifts() as $name => [$opcode, $left, $right, $expected]) {
            $cases[$name] = [$shiftResults[$opcode->value], $left, $right, $expected];
        }

        return $cases;
    }

    #[Test]
    #[DataProvider('provideDefineFunctionFromSwf')]
    public function defineFunctionFromSwf(int $frame, bool $named): void
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/define_function.swf');
        $actions = iterator_to_array($swf->tags(12), false);
        $state = new State();
        $state->stack = ['preserved'];

        new Processor()->run($actions[$frame - 1]->actions, $state);

        $this->assertSame(99, $state->variables['after_definition']);
        $this->assertArrayNotHasKey('body_executed', $state->variables);
        $this->assertInstanceOf(ScriptFunction::class, $state->variables['combine']);
        $this->assertInstanceOf(ScriptObject::class, $state->variables['combine']['prototype']);
        $this->assertSame(['preserved'], $state->stack);

        if ($named) {
            $this->assertSame($state->variables['combine'], $state->functions['combine']);
        } else {
            $this->assertArrayNotHasKey('combine', $state->functions);
        }
    }

    public static function provideDefineFunctionFromSwf(): array
    {
        return [
            'named declaration' => [1, true],
            'anonymous function assigned to a variable' => [2, false],
        ];
    }

    #[Test]
    #[DataProvider('provideCallDefinedFunctionFromSwf')]
    public function callDefinedFunctionFromSwf(int $frame, mixed $left, mixed $right, array $expected, bool $choice = false, bool $allowFunctionCall = true): void
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/define_function.swf');
        $actions = iterator_to_array($swf->tags(12), false);
        $state = new State();
        $state->variables = ['left' => $left, 'right' => $right, 'choice' => $choice, 'first' => 100, 'second' => 200];
        $state->stack = ['preserved'];
        $state->registers = ['caller-0', 'caller-1', 'caller-2', 'caller-3'];

        new Processor(allowFunctionCall: $allowFunctionCall)->run($actions[$frame - 1]->actions, $state);

        $variables = TypeUtils::toPhp($state->variables);

        foreach ($expected as $name => $value) {
            $this->assertSame($value, $variables[$name], $name);
        }

        $this->assertSame(99, $variables['after_call']);
        $this->assertSame(100, $variables['first']);
        $this->assertSame(200, $variables['second']);
        $this->assertSame(['preserved'], $state->stack);
        $this->assertSame(['caller-0', 'caller-1', 'caller-2', 'caller-3'], $state->registers);
    }

    public static function provideCallDefinedFunctionFromSwf(): array
    {
        return [
            'named function called by name' => [3, 2, 3, ['result' => 23]],
            'parameters shadow outer variables' => [4, 2, 3, ['result' => 23]],
            'argument order' => [4, 3, 2, ['result' => 32]],
            'negative arguments' => [4, -2, 3, ['result' => -17]],
            'fractional arguments' => [4, 1.5, 2, ['result' => 17.0]],
            'string arguments and return value' => [4, '2', '3', ['result' => '203']],
            'consecutive calls without arguments' => [5, 0, 0, ['first_result' => 42, 'second_result' => 42]],
            'early return exits the function' => [6, 0, 0, ['result' => 11], true],
            'return after conditional branch' => [6, 0, 0, ['result' => 22]],
            'no return yields undefined' => [7, 0, 0, ['result' => null]],
            'method receives this' => [8, 0, 0, ['result' => 100]],
            'arguments contains all arguments' => [9, 2, 3, ['result' => 3]],
            'nested function calls' => [10, 0, 0, ['result' => 10]],
            'missing parameter shadows outer variable' => [11, 2, 3, ['result' => null]],
            'function calls disabled' => [4, 2, 3, ['result' => null], false, false],
        ];
    }

    #[Test]
    public function functionalDefineFunction2()
    {
        $state = $this->loadSwfClasses(__DIR__ . '/../Fixtures/odessa-defender/eventtank.swf');

        $class = $state->variables['mx']['transitions']['easing']['Regular'];
        $this->assertInstanceOf(ScriptFunction::class, $class);
        $this->assertInstanceOf(ScriptFunction::class, $class->easeIn);
        $this->assertSame(2.1875, $class->easeIn(1, 2, 3, 4));
    }

    private function loadSwfClasses(string $file): State
    {
        $swf = new SwfFile($file);

        $state = new State();
        $processor = new Processor(allowFunctionCall: true);

        foreach ($swf->tags(DoInitActionTag::TYPE) as $tag) {
            assert($tag instanceof DoInitActionTag);

            $processor->run($tag->actions, $state);
        }

        return $state;
    }

    #[Test]
    #[DataProvider('provideIncrementAndDecrementFromSwf')]
    public function incrementAndDecrementFromSwf(int $frame, mixed $operand, mixed $expectedValue): void
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/increment_decrement.swf');
        $actions = iterator_to_array($swf->tags(12), false);
        $state = new State();
        $state->variables['operand'] = $operand;
        $state->stack = ['preserved'];
        $state->registers = ['caller-0', 'caller-1', 'caller-2', 'caller-3'];

        new Processor()->run($actions[$frame - 1]->actions, $state);

        $variables = TypeUtils::toPhp($state->variables);

        foreach (['value' => $expectedValue, 'operand' => $operand] as $name => $expected) {
            if (is_float($expected) && is_nan($expected)) {
                $this->assertIsFloat($variables[$name], $name);
                $this->assertNan($variables[$name], $name);
            } else {
                $this->assertSame($expected, $variables[$name], $name);
            }
        }

        $this->assertSame(99, $variables['after_operations']);
        $this->assertSame(['preserved'], $state->stack);
        $this->assertSame(['caller-0', 'caller-1', 'caller-2', 'caller-3'], $state->registers);
    }

    public static function provideIncrementAndDecrementFromSwf(): array
    {
        $values = [
            'positive integer' => [42, 43, 41],
            'zero' => [0, 1, -1],
            'negative integer' => [-2, -1, -3],
            'negative fraction' => [-0.5, 0.5, -1.5],
            'positive fraction' => [1.5, 2.5, 0.5],
            'above signed 32-bit range' => [2147483647, 2147483648, 2147483646],
            'below signed 32-bit range' => [-2147483648, -2147483647, -2147483649],
            'numeric string' => ['42', 43.0, 41.0],
            'fractional numeric string' => ['1.5', 2.5, 0.5],
            'non-numeric string' => ['foo', NAN, NAN],
            'empty string' => ['', NAN, NAN],
            'true' => [true, 2, 0],
            'false' => [false, 1, -1],
            'null in SWF 7' => [null, NAN, NAN],
            'NaN' => [NAN, NAN, NAN],
            'positive infinity' => [INF, INF, INF],
            'negative infinity' => [-INF, -INF, -INF],
        ];
        $cases = [];

        foreach ($values as $name => [$operand, $incremented, $decremented]) {
            $cases['increment '.$name] = [1, $operand, $incremented];
            $cases['decrement '.$name] = [2, $operand, $decremented];
        }

        return $cases;
    }

    #[Test]
    #[DataProvider('provideNumericOperationsFromSwf')]
    public function numericOperationsFromSwf(int $frame, mixed $left, mixed $right, int|float $expected): void
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/numeric_operations.swf');
        $actions = iterator_to_array($swf->tags(12), false);
        $state = new State();
        $state->variables['left'] = $leftValue = TypeUtils::toScript($left);
        $state->variables['right'] = $rightValue = TypeUtils::toScript($right);
        $state->stack = ['preserved'];
        $state->registers = ['caller-0', 'caller-1', 'caller-2', 'caller-3'];

        new Processor()->run($actions[$frame - 1]->actions, $state);

        $result = $state->variables['result'];
        $this->assertTrue(is_int($result) || is_float($result), 'The result must be a number');

        if (is_float($expected) && is_nan($expected)) {
            $this->assertNan($result);
        } elseif (is_float($expected) && is_infinite($expected)) {
            $this->assertSame($expected, $result);
        } else {
            $this->assertEquals($expected, $result);
        }

        foreach (['left' => $leftValue, 'right' => $rightValue] as $name => $operand) {
            if (is_float($operand) && is_nan($operand)) {
                $this->assertIsFloat($state->variables[$name], $name);
                $this->assertNan($state->variables[$name], $name);
            } else {
                $this->assertSame($operand, $state->variables[$name], $name);
            }
        }

        $this->assertSame(99, $state->variables['after_operations']);
        $this->assertSame(['preserved'], $state->stack);
        $this->assertSame(['caller-0', 'caller-1', 'caller-2', 'caller-3'], $state->registers);
    }

    public static function provideNumericOperationsFromSwf(): array
    {
        return [
            'divide integers' => [1, 9, 3, 3],
            'divide operand order' => [1, 3, 12, 0.25],
            'divide with fractional result' => [1, 7, 2, 3.5],
            'divide fractions' => [1, 7.5, 2.5, 3],
            'divide negative dividend' => [1, -7, 2, -3.5],
            'divide negative divisor' => [1, 7, -2, -3.5],
            'divide two negatives' => [1, -7, -2, 3.5],
            'divide zero dividend' => [1, 0, 3, 0],
            'divide numeric strings' => [1, '7.5', '2.5', 3],
            'divide booleans' => [1, false, true, 0],
            'divide non-numeric dividend' => [1, 'foo', 2, NAN],
            'divide non-numeric divisor' => [1, 2, 'foo', NAN],
            'divide null in SWF 7' => [1, null, 2, NAN],
            'divide by zero' => [1, 1, 0, INF],
            'divide negative value by zero' => [1, -1, 0, -INF],
            'divide by negative zero' => [1, 1, -0.0, -INF],
            'divide negative value by negative zero' => [1, -1, -0.0, INF],
            'divide zero by zero' => [1, 0, 0, NAN],
            'divide zero by negative zero' => [1, 0, -0.0, NAN],
            'divide by false' => [1, 1, false, INF],
            'divide infinity by finite value' => [1, INF, -2, -INF],
            'divide finite value by infinity' => [1, 3, INF, 0],
            'divide infinity by infinity' => [1, INF, INF, NAN],
            'divide NaN dividend' => [1, NAN, 2, NAN],
            'divide NaN by zero' => [1, NAN, 0, NAN],
            'divide NaN by negative zero' => [1, NAN, -0.0, NAN],
            'divide non-numeric string by zero' => [1, 'foo', 0, NAN],
            'divide null by zero in SWF 7' => [1, null, 0, NAN],
            'divide infinity by zero' => [1, INF, 0, INF],
            'divide infinity by negative zero' => [1, INF, -0.0, -INF],
            'divide negative infinity by negative zero' => [1, -INF, -0.0, INF],
            'divide NaN divisor' => [1, 2, NAN, NAN],

            'modulo integers' => [2, 17, 5, 2],
            'modulo operand order' => [2, 5, 17, 5],
            'modulo exact multiple' => [2, 15, 5, 0],
            'modulo negative dividend' => [2, -17, 5, -2],
            'modulo negative divisor' => [2, 17, -5, 2],
            'modulo two negatives' => [2, -17, -5, -2],
            'modulo fractional dividend' => [2, 5.5, 2, 1.5],
            'modulo fractional divisor' => [2, 5, 1.5, 0.5],
            'modulo negative fraction' => [2, -5.5, 2, -1.5],
            'modulo divisor below one' => [2, 1.25, 0.5, 0.25],
            'modulo large number' => [2, 4294967297, 2, 1],
            'modulo zero dividend' => [2, 0, 3, 0],
            'modulo numeric strings' => [2, '5.5', '2', 1.5],
            'modulo booleans' => [2, false, true, 0],
            'modulo non-numeric dividend' => [2, 'foo', 2, NAN],
            'modulo non-numeric divisor' => [2, 2, 'foo', NAN],
            'modulo null in SWF 7' => [2, null, 2, NAN],
            'modulo zero divisor' => [2, 1, 0, NAN],
            'modulo floating zero divisor' => [2, 1, 0.0, NAN],
            'modulo negative zero divisor' => [2, 1, -0.0, NAN],
            'modulo zero by zero' => [2, 0, 0, NAN],
            'modulo NaN by zero' => [2, NAN, 0, NAN],
            'modulo false divisor' => [2, 1, false, NAN],
            'modulo finite value by infinity' => [2, 5, INF, 5],
            'modulo infinite dividend' => [2, INF, 2, NAN],
            'modulo NaN dividend' => [2, NAN, 2, NAN],
            'modulo NaN divisor' => [2, 2, NAN, NAN],

            'multiply integers' => [3, 6, 7, 42],
            'multiply fractions' => [3, 1.5, 2.5, 3.75],
            'multiply negative left operand' => [3, -6, 7, -42],
            'multiply negative right operand' => [3, 6, -7, -42],
            'multiply two negatives' => [3, -6, -7, 42],
            'multiply zero' => [3, 7, 0, 0],
            'multiply above signed 32-bit range' => [3, 2147483648, 2, 4294967296],
            'multiply numeric strings' => [3, '1.5', '2', 3],
            'multiply true' => [3, true, 7, 7],
            'multiply false' => [3, 7, false, 0],
            'multiply non-numeric left operand' => [3, 'foo', 2, NAN],
            'multiply non-numeric right operand' => [3, 2, 'foo', NAN],
            'multiply null in SWF 7' => [3, null, 2, NAN],
            'multiply infinity by negative value' => [3, INF, -2, -INF],
            'multiply two infinities' => [3, -INF, -INF, INF],
            'multiply infinity by zero' => [3, INF, 0, NAN],
            'multiply NaN left operand' => [3, NAN, 2, NAN],
            'multiply NaN right operand' => [3, 2, NAN, NAN],
        ];
    }

    #[Test]
    public function extendsFromSwf(): void
    {
        $state = $this->loadSwfClasses(__DIR__.'/../Fixtures/extends.swf');
        $base = $state->variables['ExtendsBase'];
        $child = $state->variables['ExtendsChild'];

        $this->assertInstanceOf(ScriptFunction::class, $base);
        $this->assertInstanceOf(ScriptFunction::class, $child);
        $this->assertInstanceOf(ScriptObject::class, $base['prototype']);
        $this->assertInstanceOf(ScriptObject::class, $child['prototype']);
        $this->assertNotSame($base['prototype'], $child['prototype']);
        $this->assertSame($base['prototype'], $child['prototype']['__proto__']);
        $this->assertSame($base, $child['prototype']['__constructor__']);
        $this->assertSame(0, $base['constructorCalls']);
        $this->assertSame(0, $child['constructorCalls']);
        $this->assertInstanceOf(ScriptFunction::class, $base['prototype']['inheritedMethod']);
        $this->assertInstanceOf(ScriptFunction::class, $child['prototype']['childMethod']);
        $this->assertSame(10, $base['prototype']['inheritedMethod']());
        $this->assertSame(20, $child['prototype']['childMethod']());
        $this->assertArrayNotHasKey('childMethod', iterator_to_array($base['prototype']));
        $this->assertSame([], $state->stack);
    }

    #[Test]
    public function extendsReplacesPrototypeFromSwf(): void
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/extends.swf');
        $processor = new Processor();
        $state = new State();
        $state->stack = ['preserved'];
        $previousPrototype = null;

        foreach ($swf->tags(DoInitActionTag::TYPE) as $tag) {
            assert($tag instanceof DoInitActionTag);

            $extendsIndex = array_find_key($tag->actions, fn (ActionRecord $action) => $action->opcode === Opcode::ActionExtends);

            if ($extendsIndex === null) {
                $processor->run($tag->actions, $state);
                continue;
            }

            // Pause the real class initializer immediately before ActionExtends.
            $processor->run(array_slice($tag->actions, 0, $extendsIndex), $state);
            $child = $state->stack[count($state->stack) - 2];
            $this->assertSame($state->variables['ExtendsChild'], $child);
            $this->assertSame($state->variables['ExtendsBase'], $state->stack[array_key_last($state->stack)]);
            $previousPrototype = $child['prototype'];
            $previousPrototype['previous_property'] = 42;

            $processor->run(array_slice($tag->actions, $extendsIndex), $state);
        }

        $this->assertInstanceOf(ScriptObject::class, $previousPrototype);
        $this->assertSame(['preserved'], $state->stack);
        $this->assertSame(0, $state->variables['ExtendsBase']['constructorCalls']);
        $this->assertNotSame($previousPrototype, $state->variables['ExtendsChild']['prototype']);
        $this->assertArrayNotHasKey('previous_property', iterator_to_array($state->variables['ExtendsChild']['prototype']));
        $this->assertArrayNotHasKey('__proto__', iterator_to_array($previousPrototype));
        $this->assertSame(42, $previousPrototype['previous_property']);
    }

    #[Test]
    #[DataProvider('provideNewMethodFromSwf')]
    public function newMethodFromSwf(string $method, array $arguments, array $expected, bool $allowFunctionCall = true): void
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/new_method.swf');
        $processor = new Processor(allowFunctionCall: $allowFunctionCall);
        $state = new State();
        $state->stack = ['preserved'];

        foreach ($swf->tags(DoInitActionTag::TYPE) as $tag) {
            assert($tag instanceof DoInitActionTag);
            $processor->run($tag->actions, $state);
        }

        $entry = $state->variables['NewMethodFixture'][$method];
        $this->assertInstanceOf(ScriptFunction::class, $entry);
        // Enter the fixture directly so disabled calls still exercise ActionNewMethod.
        $result = $entry(...$arguments);

        $this->assertInstanceOf(ScriptObject::class, $result);
        $instance = $result['instance'];
        $ctor = $result['ctor'];
        $holder = $result['holder'];
        $this->assertInstanceOf(ScriptObject::class, $instance);
        $this->assertInstanceOf(ScriptFunction::class, $ctor);
        $this->assertNotSame($holder, $instance);
        $this->assertNotSame($ctor['prototype'], $instance);
        $this->assertSame(77, $instance['marker']);
        $this->assertSame(['marker' => 77], iterator_to_array($ctor['prototype']));
        $this->assertArrayNotHasKey('replacement', iterator_to_array($instance));

        foreach ($expected as $name => $value) {
            $this->assertSame($value, TypeUtils::toPhp($instance[$name]), $name);
        }

        foreach (['first', 'second', 'argumentCount', 'initialized', 'value'] as $name) {
            $this->assertArrayNotHasKey($name, iterator_to_array($holder), $name);

            if (!$allowFunctionCall) {
                $this->assertArrayNotHasKey($name, iterator_to_array($instance), $name);
            }
        }

        if ($method === 'consecutive') {
            $this->assertInstanceOf(ScriptObject::class, $result['second']);
            $this->assertNotSame($instance, $result['second']);
            $this->assertSame(22, $result['second']['value']);
            $this->assertSame(77, $result['second']['marker']);
        }

        $this->assertSame(['preserved'], $state->stack);
    }

    public static function provideNewMethodFromSwf(): array
    {
        return [
            'named member with two arguments' => ['named', [2, 3], ['argumentCount' => 2, 'first' => 2, 'second' => 3]],
            'argument order' => ['named', [3, 2], ['argumentCount' => 2, 'first' => 3, 'second' => 2]],
            'negative arguments' => ['named', [-2, -3], ['argumentCount' => 2, 'first' => -2, 'second' => -3]],
            'fractional arguments' => ['named', [1.5, 2.5], ['argumentCount' => 2, 'first' => 1.5, 'second' => 2.5]],
            'string arguments' => ['named', ['left', 'right'], ['argumentCount' => 2, 'first' => 'left', 'second' => 'right']],
            'boolean arguments' => ['named', [true, false], ['argumentCount' => 2, 'first' => true, 'second' => false]],
            'null arguments' => ['named', [null, null], ['argumentCount' => 2, 'first' => null, 'second' => null]],
            'constructor without arguments' => ['withoutArguments', [], ['argumentCount' => 0, 'initialized' => true]],
            'computed member name' => ['computed', [2, 3], ['argumentCount' => 2, 'first' => 2, 'second' => 3]],
            'constructor reference with undefined method name' => ['direct', [2, 3], ['argumentCount' => 2, 'first' => 2, 'second' => 3]],
            'primitive return value is discarded' => ['returnsPrimitive', [], ['initialized' => true]],
            'object return value is discarded' => ['returnsObject', [], ['initialized' => true]],
            'consecutive constructions create distinct instances' => ['consecutive', [], ['value' => 11]],
            'named constructor calls disabled' => ['named', [2, 3], [], false],
            'constructor calls disabled without arguments' => ['withoutArguments', [], [], false],
            'direct constructor calls disabled' => ['direct', [2, 3], [], false],
        ];
    }

    #[Test]
    #[DataProvider('provideNewMethodWithNamespaceFromSwf')]
    public function newMethodWithNamespaceFromSwf(string $method, array $arguments, string $namespace, array $expected): void
    {
        $state = $this->loadSwfClasses(__DIR__.'/../Fixtures/new_method.swf');
        $package = $state->variables['newmethod'];
        $nestedPackage = $package['nested'];
        $ctor = ($namespace === 'newmethod' ? $package : $nestedPackage)['Value'];
        $entry = $state->variables['NewMethodFixture'][$method];

        $this->assertInstanceOf(ScriptFunction::class, $entry);
        $this->assertInstanceOf(ScriptFunction::class, $ctor);
        $this->assertNotSame($package['Value'], $nestedPackage['Value']);

        $instance = $entry(...$arguments);

        $this->assertInstanceOf(ScriptObject::class, $instance);
        $this->assertNotSame($ctor['prototype'], $instance);
        $this->assertSame($namespace, TypeUtils::toPhp($instance['origin']));
        $this->assertSame(count($arguments), $instance['argumentCount']);

        foreach ($expected as $name => $value) {
            $this->assertSame($value, TypeUtils::toPhp($instance[$name]), $name);
        }

        foreach (['first', 'second', 'argumentCount', 'origin'] as $name) {
            $this->assertArrayNotHasKey($name, iterator_to_array($package));
            $this->assertArrayNotHasKey($name, iterator_to_array($nestedPackage));
        }

        $this->assertSame([], $state->stack);
    }

    public static function provideNewMethodWithNamespaceFromSwf(): array
    {
        return [
            'class in a namespace' => ['namespaced', [2, 3], 'newmethod', ['first' => 2, 'second' => 3]],
            'argument order in a namespace' => ['namespaced', [3, 2], 'newmethod', ['first' => 3, 'second' => 2]],
            'string arguments in a namespace' => ['namespaced', ['left', 'right'], 'newmethod', ['first' => 'left', 'second' => 'right']],
            'class in a nested namespace' => ['nestedNamespace', [4, 5], 'newmethod.nested', ['first' => 4, 'second' => 5]],
            'namespaced constructor without arguments' => ['namespacedWithoutArguments', [], 'newmethod', []],
        ];
    }

    #[Test]
    #[DataProvider('provideNewObjectWithCustomClassFromSwf')]
    public function newObjectWithCustomClassFromSwf(string $method, array $arguments, bool $allowFunctionCall = true): void
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/new_object.swf');
        $processor = new Processor(allowFunctionCall: $allowFunctionCall);
        $state = new State();
        $state->stack = ['preserved'];

        foreach ($swf->tags(DoInitActionTag::TYPE) as $tag) {
            assert($tag instanceof DoInitActionTag);
            $processor->run($tag->actions, $state);
        }

        $ctor = $state->variables['NewObjectValue'];
        $entry = $state->variables['NewObjectFixture'][$method];
        $this->assertInstanceOf(ScriptFunction::class, $ctor);
        $this->assertInstanceOf(ScriptFunction::class, $entry);
        // Enter the fixture directly so disabled calls still exercise ActionNewObject.
        $instance = $entry(...$arguments);
        $secondInstance = $entry(...$arguments);

        $this->assertInstanceOf(ScriptObject::class, $instance);
        $this->assertNotInstanceOf(UnknownObject::class, $instance, 'NewObject must resolve NewObjectValue in the enclosing scope.');
        $this->assertInstanceOf(ScriptObject::class, $secondInstance);
        $this->assertNotSame($instance, $secondInstance);
        $this->assertNotSame($ctor['prototype'], $instance);
        $this->assertInstanceOf(ScriptFunction::class, $instance['getFirst']);

        foreach (['first', 'second', 'argumentCount', 'initialized'] as $name) {
            $this->assertArrayNotHasKey($name, iterator_to_array($ctor));
            $this->assertArrayNotHasKey($name, iterator_to_array($ctor['prototype']));

            if (!$allowFunctionCall) {
                $this->assertArrayNotHasKey($name, iterator_to_array($instance));
            }
        }

        if ($allowFunctionCall) {
            $this->assertTrue($instance['initialized']);
            $this->assertSame(count($arguments), $instance['argumentCount']);

            foreach ($arguments as $index => $value) {
                $this->assertSame($value, TypeUtils::toPhp($instance[$index === 0 ? 'first' : 'second']));
            }

            if ($arguments !== []) {
                $this->assertSame($arguments[0], TypeUtils::toPhp($instance['getFirst']()));
                $instance['first'] = 99;
                $this->assertSame($arguments[0], TypeUtils::toPhp($secondInstance['first']));
            }
        }

        $this->assertSame(['preserved'], $state->stack);
    }

    public static function provideNewObjectWithCustomClassFromSwf(): array
    {
        return [
            'custom class with two arguments' => ['create', [2, 3]],
            'argument order' => ['create', [3, 2]],
            'negative arguments' => ['create', [-2, -3]],
            'fractional arguments' => ['create', [1.5, 2.5]],
            'string arguments' => ['create', ['left', 'right']],
            'boolean arguments' => ['create', [true, false]],
            'null arguments' => ['create', [null, null]],
            'constructor without arguments' => ['withoutArguments', []],
            'constructor calls disabled' => ['create', [2, 3], false],
            'constructor calls disabled without arguments' => ['withoutArguments', [], false],
        ];
    }

    #[Test]
    #[DataProvider('provideComparisonsFromSwf')]
    public function comparisonsFromSwf(int $frame, mixed $left, mixed $right, ?bool $expected): void
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/comparisons.swf');
        $tags = iterator_to_array($swf->tags(12), false);
        $state = new State();
        $state->variables['left'] = TypeUtils::toScript($left);
        $state->variables['right'] = TypeUtils::toScript($right);
        $state->stack = ['preserved'];
        $state->registers = ['caller-0', 'caller-1', 'caller-2', 'caller-3'];

        new Processor()->run($tags[$frame - 1]->actions, $state);

        $this->assertArrayHasKey('result', $state->variables);
        $this->assertSame($expected, $state->variables['result']);
        $this->assertSame(99, $state->variables['after_operations']);
        $this->assertSame(['preserved'], $state->stack);
        $this->assertSame(['caller-0', 'caller-1', 'caller-2', 'caller-3'], $state->registers);
    }

    public static function provideComparisonsFromSwf(): array
    {
        $object = new ScriptObject(['value' => 42]);
        $array = new ScriptArray(1, 2);

        return [
            'less2 smaller integer' => [1, 2, 3, true],
            'less2 larger integer' => [1, 3, 2, false],
            'less2 equal integers' => [1, 3, 3, false],
            'less2 negative integers' => [1, -3, -2, true],
            'less2 fractions' => [1, 1.5, 2.5, true],
            'less2 integer and float' => [1, 2, 2.0, false],
            'less2 signed zero' => [1, -0.0, 0, false],
            'less2 negative infinity' => [1, -INF, 0, true],
            'less2 positive infinity' => [1, 0, INF, true],
            'less2 equal infinities' => [1, INF, INF, false],
            'less2 strings' => [1, 'alpha', 'beta', true],
            'less2 reversed strings' => [1, 'beta', 'alpha', false],
            'less2 equal strings' => [1, 'alpha', 'alpha', false],
            'less2 case sensitive strings' => [1, 'Z', 'a', true],
            'less2 numeric strings compare lexically' => [1, '10', '2', true],
            'less2 reversed numeric strings compare lexically' => [1, '2', '10', false],
            'less2 string prefix' => [1, 'a', 'aa', true],
            'less2 empty string and string' => [1, '', 'a', true],
            'less2 numeric string and number' => [1, '2', 10, true],
            'less2 number and numeric string' => [1, 2, '10', true],
            'less2 booleans' => [1, false, true, true],
            'less2 boolean and number' => [1, true, 2, true],
            'less2 number and boolean' => [1, 0, true, true],
            // ActionLess2 returns undefined for NaN, represented by PHP null.
            'less2 NaN on left' => [1, NAN, 0, null],
            'less2 NaN on right' => [1, 0, NAN, null],
            'less2 two NaNs' => [1, NAN, NAN, null],
            'less2 nonnumeric string and number' => [1, 'hello', 0, null],
            'less2 empty string and number' => [1, '', 1, null],
            'less2 null in SWF 7' => [1, null, 1, null],

            'equals2 equal integers' => [2, 42, 42, true],
            'equals2 different integers' => [2, 42, 43, false],
            'equals2 integer and float' => [2, 42, 42.0, true],
            'equals2 signed zero' => [2, 0, -0.0, true],
            'equals2 equal infinities' => [2, INF, INF, true],
            'equals2 opposite infinities' => [2, INF, -INF, false],
            'equals2 two NaNs in Flash 7' => [2, NAN, NAN, true],
            'equals2 NaN and number' => [2, NAN, 0, false],
            'equals2 NaN and string' => [2, NAN, 'NaN', false],
            'equals2 equal strings' => [2, 'hello', 'hello', true],
            'equals2 case sensitive strings' => [2, 'hello', 'Hello', false],
            'equals2 numeric strings stay strings' => [2, '01', '1', false],
            'equals2 numeric string and number' => [2, '42', 42, true],
            'equals2 number and numeric string' => [2, 42, '42', true],
            'equals2 exponent string and number' => [2, '1e2', 100, true],
            'equals2 nonnumeric string and number' => [2, 'hello', 0, false],
            'equals2 empty string and zero' => [2, '', 0, false],
            'equals2 equal booleans' => [2, true, true, true],
            'equals2 different booleans' => [2, true, false, false],
            'equals2 boolean and number' => [2, true, 1, true],
            'equals2 boolean and other nonzero number' => [2, true, 2, false],
            'equals2 boolean and numeric string' => [2, false, '0', true],
            'equals2 nulls' => [2, null, null, true],
            'equals2 null and zero' => [2, null, 0, false],
            'equals2 null and boolean' => [2, null, false, false],
            'equals2 null and empty string' => [2, null, '', false],
            'equals2 same object' => [2, $object, $object, true],
            'equals2 distinct objects' => [2, $object, new ScriptObject(['value' => 42]), false],
            'equals2 same array' => [2, $array, $array, true],
            'equals2 distinct arrays' => [2, $array, new ScriptArray(1, 2), false],

            'not true' => [3, true, null, false],
            'not false' => [3, false, null, true],
            'not zero' => [3, 0, null, true],
            'not negative zero' => [3, -0.0, null, true],
            'not positive integer' => [3, 1, null, false],
            'not negative integer' => [3, -1, null, false],
            'not fraction' => [3, 0.5, null, false],
            'not positive infinity' => [3, INF, null, false],
            'not negative infinity' => [3, -INF, null, false],
            'not NaN' => [3, NAN, null, true],
            'not empty string' => [3, '', null, true],
            'not zero string in SWF 7' => [3, '0', null, false],
            'not nonnumeric string in SWF 7' => [3, 'hello', null, false],
            'not false string in SWF 7' => [3, 'false', null, false],
            'not whitespace string in SWF 7' => [3, ' ', null, false],
            'not null' => [3, null, null, true],
            'not object' => [3, new ScriptObject(), null, false],
            'not empty array' => [3, new ScriptArray(), null, false],
            'not nonempty array' => [3, $array, null, false],
        ];
    }

    #[Test]
    #[DataProvider('provideGlobalFromSwf')]
    public function globalFromSwf(int $frame, mixed $input, array $expected): void
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/global.swf');
        $tags = iterator_to_array($swf->tags(12), false);
        $state = new State();
        $state->variables = ['value' => 42, 'input' => TypeUtils::toScript($input)];
        $state->stack = ['preserved'];
        $state->registers = ['caller-0', 'caller-1', 'caller-2', 'caller-3'];

        new Processor(allowFunctionCall: true)->run($tags[$frame - 1]->actions, $state);

        foreach ($expected as $name => $value) {
            $this->assertArrayHasKey($name, $state->variables);
            $this->assertSame($value, TypeUtils::toPhp($state->variables[$name]), $name);
        }

        if ($frame === 9) {
            $this->assertSame($state->variables['alias'], $state->variables['namespace']['child']);
        }

        $this->assertArrayNotHasKey('missing', $state->variables);
        $this->assertSame(99, $state->variables['after_operations']);
        $this->assertSame(['preserved'], $state->stack);
        $this->assertSame(['caller-0', 'caller-1', 'caller-2', 'caller-3'], $state->registers);
    }

    public static function provideGlobalFromSwf(): array
    {
        $object = new ScriptObject(['answer' => 42]);

        return [
            'read a global property' => [1, null, ['result' => 42, 'value' => 42]],
            'write a global integer' => [2, 23, ['result' => 23, 'value' => 23]],
            'write a global zero' => [2, 0, ['result' => 0, 'value' => 0]],
            'write a global fraction' => [2, 1.5, ['result' => 1.5, 'value' => 1.5]],
            'write a global string' => [2, 'hello', ['result' => 'hello', 'value' => 'hello']],
            'write a global empty string' => [2, '', ['result' => '', 'value' => '']],
            'write a global boolean' => [2, false, ['result' => false, 'value' => false]],
            'write a global null' => [2, null, ['result' => null, 'value' => null]],
            'global object values preserve identity' => [2, $object, ['result' => $object, 'value' => $object]],
            'write through an alias' => [3, 11, ['result' => 11, 'value' => 11, 'other' => 23, 'alias_result' => 23]],
            'parameter does not mask an explicit global read' => [4, 11, ['result' => 42, 'value' => 42, 'seenLocal' => 11]],
            'write from a function with a shadowing parameter' => [5, 11, ['result' => 11, 'value' => 11]],
            'write from a nested function' => [6, 11, ['result' => 11, 'value' => 11]],
            'global method receives global object as this' => [7, 11, ['result' => 23, 'value' => 11]],
            'unqualified global read from a function' => [8, 11, ['result' => 11, 'value' => 11]],
            'nested global object remains shared' => [9, 11, ['result' => 11, 'alias_result' => 23]],
            'alias observes later global writes' => [10, 11, ['result' => 11, 'value' => 23, 'alias_result' => 23]],
            'missing global property is undefined' => [11, null, ['result' => null, 'value' => 42]],
            'repeated access returns the same global object' => [12, null, ['result' => true]],
        ];
    }

    #[Test]
    #[DataProvider('provideGlobalFromChildContextFromSwf')]
    public function globalFromChildContextFromSwf(int $frame, int $depth, int $expectedRootValue, int $expectedResult): void
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/global.swf');
        $tags = iterator_to_array($swf->tags(12), false);
        $root = new State();
        $root->variables = ['value' => 42];
        $root->stack = ['root-preserved'];
        $state = $root;

        for ($index = 0; $index < $depth; ++$index) {
            $state = new State($state);
            $state->variables = ['value' => 7, 'input' => 23];
        }

        $state->stack = ['child-preserved'];

        new Processor(allowFunctionCall: true)->run($tags[$frame - 1]->actions, $state);

        $this->assertSame($expectedRootValue, $root->variables['value']);
        $this->assertSame($expectedResult, $state->variables['result']);
        $this->assertSame(99, $state->variables['after_operations']);
        $this->assertArrayNotHasKey('result', $root->variables);
        $this->assertArrayNotHasKey('after_operations', $root->variables);
        $this->assertSame(['root-preserved'], $root->stack);
        $this->assertSame(['child-preserved'], $state->stack);

        for ($context = $state; $context !== $root; $context = $context->parent) {
            $this->assertSame(7, $context->variables['value']);
        }
    }

    public static function provideGlobalFromChildContextFromSwf(): array
    {
        return [
            'read bypasses a local variable' => [1, 1, 42, 42],
            'read bypasses two local scopes' => [1, 2, 42, 42],
            'write bypasses a local variable' => [2, 1, 23, 23],
            'write bypasses two local scopes' => [2, 2, 23, 23],
            'function writes to root from a child context' => [5, 1, 23, 23],
            'nested function writes to root from a grandchild context' => [6, 2, 23, 23],
        ];
    }

    #[Test]
    public function globalIsSharedAcrossExecutionsFromSwf(): void
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/global.swf');
        $tags = iterator_to_array($swf->tags(12), false);
        $processor = new Processor();
        $root = new State();
        $writer = new State($root);
        $writer->variables['input'] = 23;
        $reader = new State($root);
        $isolatedRoot = new State();

        $processor->run($tags[1]->actions, $writer);
        $processor->run($tags[0]->actions, $reader);
        $processor->run($tags[0]->actions, $isolatedRoot);

        $this->assertSame(23, $root->variables['value']);
        $this->assertSame(23, $reader->variables['result']);
        $this->assertNull($isolatedRoot->variables['result']);
        $this->assertArrayNotHasKey('value', $isolatedRoot->variables);
        $this->assertArrayNotHasKey('value', $writer->variables);
        $this->assertArrayNotHasKey('value', $reader->variables);
        $this->assertSame([], $root->stack);
        $this->assertSame([], $writer->stack);
        $this->assertSame([], $reader->stack);
        $this->assertSame([], $isolatedRoot->stack);
    }

    #[Test]
    #[DataProvider('provideImplementsFromSwf')]
    public function implementsFromSwf(string $className, array $interfaceNames, array $expectedMethods): void
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/implements.swf');
        $state = new State();
        $state->stack = ['preserved'];
        $processor = new Processor();
        $implementsCount = 0;

        foreach ($swf->tags(DoInitActionTag::TYPE) as $tag) {
            assert($tag instanceof DoInitActionTag);

            foreach ($tag->actions as $action) {
                if ($action->opcode === Opcode::ActionImplementsOp) {
                    ++$implementsCount;
                }
            }

            $processor->run($tag->actions, $state);
        }

        $this->assertSame(2, $implementsCount);
        $ctor = $state->variables[$className];
        $this->assertInstanceOf(ScriptFunction::class, $ctor);
        $this->assertSame(0, $state->variables['ImplementsSingle']['constructorCalls']);
        $this->assertSame(0, $state->variables['ImplementsMultiple']['constructorCalls']);

        // Interface metadata has no public consumer until instanceof is implemented.
        $interfaces = new \ReflectionProperty(ScriptFunction::class, 'interfaces')->getValue($ctor);
        $this->assertCount(count($interfaceNames), $interfaces);

        foreach ($interfaceNames as $interfaceName) {
            $interface = $state->variables[$interfaceName];
            $this->assertInstanceOf(ScriptFunction::class, $interface);
            $this->assertContains($interface, $interfaces);
        }

        foreach ($expectedMethods as $method => $expected) {
            $this->assertInstanceOf(ScriptFunction::class, $ctor['prototype'][$method]);
            $this->assertSame($expected, $ctor['prototype'][$method]());
        }

        $this->assertSame([], new \ReflectionProperty(ScriptFunction::class, 'interfaces')->getValue($state->variables['ImplementsFixture']));
        $this->assertSame(['preserved'], $state->stack);
    }

    public static function provideImplementsFromSwf(): array
    {
        return [
            'one interface' => ['ImplementsSingle', ['ImplementsFirst'], ['first' => 11]],
            'two interfaces' => ['ImplementsMultiple', ['ImplementsFirst', 'ImplementsSecond'], ['first' => 11, 'second' => 22]],
        ];
    }

    #[Test]
    public function implementsWithZeroInterfacesPreservesStackFromSwf(): void
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/implements.swf');
        $state = $this->loadSwfClasses(__DIR__.'/../Fixtures/implements.swf');
        $ctor = $state->variables['ImplementsFixture'];
        $prototype = $ctor['prototype'];
        $implementsAction = null;

        foreach ($swf->tags(DoInitActionTag::TYPE) as $tag) {
            assert($tag instanceof DoInitActionTag);

            foreach ($tag->actions as $action) {
                if ($action->opcode === Opcode::ActionImplementsOp) {
                    $implementsAction = $action;
                    break 2;
                }
            }
        }

        $this->assertInstanceOf(ActionRecord::class, $implementsAction);
        // MTASC emits ImplementsOp only for nonempty interface lists.
        $state->stack = ['preserved', 0, $ctor];

        new Processor()->execute($state, $implementsAction);

        $this->assertSame(['preserved'], $state->stack);
        $this->assertSame($prototype, $ctor['prototype']);
        $this->assertSame([], new \ReflectionProperty(ScriptFunction::class, 'interfaces')->getValue($ctor));
    }

    #[Test]
    #[DataProvider('provideUnresolvedNewMethodFromSwf')]
    public function unresolvedNewMethodFromSwf(string $method, array $arguments, string $expectedName, array $expectedArguments, bool $allowFunctionCall = true): void
    {
        $swf = new SwfFile(__DIR__.'/../Fixtures/new_method.swf');
        $processor = new Processor(allowFunctionCall: $allowFunctionCall);
        $state = new State();
        $state->stack = ['preserved'];

        foreach ($swf->tags(DoInitActionTag::TYPE) as $tag) {
            assert($tag instanceof DoInitActionTag);
            $processor->run($tag->actions, $state);
        }

        $registers = $state->registers;
        $entry = $state->variables['NewMethodFixture'][$method];
        $this->assertInstanceOf(ScriptFunction::class, $entry);
        // Enter the fixture directly so disabled calls still exercise ActionNewMethod.
        $result = $entry(...$arguments);

        $this->assertInstanceOf(ScriptObject::class, $result);
        $instance = $result['instance'];
        $this->assertInstanceOf(UnknownObject::class, $instance);
        $this->assertSame($expectedName, $instance->name);
        $this->assertSame($expectedArguments, TypeUtils::toPhp($instance->arguments));
        $this->assertSame([], iterator_to_array($instance));
        $this->assertSame(99, $result['after']);
        $this->assertInstanceOf(ScriptObject::class, $result['holder']);
        $this->assertNotSame($instance, $result['holder']);
        $this->assertArrayNotHasKey('Missing', iterator_to_array($result['holder']));

        if ($method === 'unavailableMember') {
            $this->assertSame($arguments[0], TypeUtils::toPhp($result['holder']['Ctor']));
        }

        $secondResult = $entry(...$arguments);
        $this->assertInstanceOf(UnknownObject::class, $secondResult['instance']);
        $this->assertNotSame($instance, $secondResult['instance']);
        $this->assertSame(['preserved'], $state->stack);
        $this->assertSame($registers, $state->registers);
    }

    public static function provideUnresolvedNewMethodFromSwf(): array
    {
        $object = new ScriptObject(['marker' => 77]);

        return [
            'missing named member' => ['missingMember', [2, 3], 'Missing', [2, 3]],
            'missing member preserves argument order' => ['missingMember', [3, 2], 'Missing', [3, 2]],
            'missing member with string arguments' => ['missingMember', ['left', 'right'], 'Missing', ['left', 'right']],
            'missing member with boolean and null arguments' => ['missingMember', [false, null], 'Missing', [false, null]],
            'missing member preserves object arguments' => ['missingMember', [$object, 3], 'Missing', [$object, 3]],
            'missing member without arguments' => ['missingMemberWithoutArguments', [], 'Missing', []],
            'missing computed member' => ['missingComputedMember', [2, 3], 'Missing', [2, 3]],
            'null member constructor' => ['unavailableMember', [null, 2, 3], 'Ctor', [2, 3]],
            'numeric member is not a constructor' => ['unavailableMember', [42, 2, 3], 'Ctor', [2, 3]],
            'boolean member is not a constructor' => ['unavailableMember', [false, 2, 3], 'Ctor', [2, 3]],
            'object member is not a constructor' => ['unavailableMember', [$object, 2, 3], 'Ctor', [2, 3]],
            'null direct constructor' => ['unavailableDirect', [null, 2, 3], '', [2, 3]],
            'absent direct constructor argument' => ['unavailableDirect', [], '', [null, null]],
            'numeric direct constructor' => ['unavailableDirect', [42, 2, 3], '', [2, 3]],
            'object direct constructor' => ['unavailableDirect', [$object, 2, 3], '', [2, 3]],
            'missing member with function calls disabled' => ['missingMember', [2, 3], 'Missing', [2, 3], false],
            'null direct constructor with function calls disabled' => ['unavailableDirect', [null, 2, 3], '', [2, 3], false],
        ];
    }
}
