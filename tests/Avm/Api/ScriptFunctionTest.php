<?php

namespace Arakne\Tests\Swf\Avm\Api;

use Arakne\Swf\Avm\Api\ScriptArray;
use Arakne\Swf\Avm\Api\ScriptFunction;
use Arakne\Swf\Avm\Api\ScriptObject;
use Arakne\Swf\Avm\Api\ScriptString;
use Arakne\Swf\Avm\Internal\GlobalObject;
use Arakne\Swf\Avm\Processor;
use Arakne\Swf\Avm\State;
use Arakne\Swf\Avm\TypeUtils;
use Arakne\Swf\Parser\Structure\Action\DefineFunction2Data;
use Arakne\Swf\Parser\Structure\Action\DefineFunctionData;
use Arakne\Swf\SwfFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ScriptFunctionTest extends TestCase
{
    private function loadFunctions(int $version): array
    {
        $swf = new SwfFile(__DIR__.'/../../Fixtures/script_function'.($version === 2 ? '2' : '').'.swf');
        $state = new State();
        $state->variables = ['captured' => 'initial', 'first' => 111, 'second' => 222];
        $state->stack = ['preserved'];
        $processor = new Processor(allowFunctionCall: true);

        foreach ($swf->tags($version === 2 ? 59 : 12) as $tag) {
            $processor->run($tag->actions, $state);
        }

        return [$state, $version === 2 ? $state->variables['ScriptFunctionFixture']['prototype'] : $state->variables];
    }

    #[Test]
    public function createsAnIndependentPrototype(): void
    {
        $state = new State();
        $definition = new DefineFunctionData('', [], 0);
        $first = new ScriptFunction($definition, [], $state, new Processor());
        $second = new ScriptFunction($definition, [], $state, new Processor());

        $this->assertSame('[object Function]', (string) $first);
        $this->assertInstanceOf(ScriptObject::class, $first['prototype']);
        $this->assertNotSame($first['prototype'], $second['prototype']);
        $first['prototype']['marker'] = 77;
        $this->assertArrayNotHasKey('marker', iterator_to_array($second['prototype']));
        $this->assertNull($first());
    }

    #[Test]
    #[DataProvider('provideInvocation')]
    public function invocation(int $version, string $invocation, array $arguments): void
    {
        [$state, $functions] = $this->loadFunctions($version);
        $function = $functions['probe'];
        $receiver = new ScriptObject(['value' => 99]);
        $registers = $state->registers;

        $result = match ($invocation) {
            'call' => $function->call($receiver, ...$arguments),
            'apply' => $function->apply($receiver, $arguments),
            'invoke' => $function->bindTo($receiver)(...$arguments),
        };

        $this->assertInstanceOf(ScriptObject::class, $result);
        $this->assertSame($receiver, $result['receiver']);
        $this->assertSame($arguments[0] ?? null, TypeUtils::toPhp($result['first']));
        $this->assertSame($arguments[1] ?? null, TypeUtils::toPhp($result['second']));
        $this->assertInstanceOf(ScriptArray::class, $result['args']);
        $this->assertSame(count($arguments), $result['args']->length);
        $this->assertSame($arguments, TypeUtils::toPhp($result['args']));
        $this->assertSame('initial', TypeUtils::toPhp($result['captured']));
        $this->assertSame('constant-from-definition', TypeUtils::toPhp($result['literal']));
        $this->assertSame(111, $state->variables['first']);
        $this->assertSame(222, $state->variables['second']);
        $this->assertArrayNotHasKey('arguments', $state->variables);
        $this->assertSame(['preserved'], $state->stack);
        $this->assertSame($registers, $state->registers);
        $this->assertNull($state->return);
    }

    public static function provideInvocation(): array
    {
        $cases = [];

        foreach ([1, 2] as $version) {
            foreach (['call', 'apply', 'invoke'] as $invocation) {
                foreach (['none' => [], 'single integer' => [7], 'ordered integers' => [2, 3], 'extra argument' => [2, 3, 4], 'strings' => ['left', 'right'], 'false and null' => [false, null], 'object references' => [new ScriptObject(), new ScriptObject()]] as $name => $arguments) {
                    $cases['DefineFunction'.$version.' '.$invocation.' '.$name] = [$version, $invocation, $arguments];
                }
            }
        }

        return $cases;
    }

    #[Test]
    #[DataProvider('provideVersions')]
    public function bindingDoesNotMutateOriginalFunction(int $version): void
    {
        [, $functions] = $this->loadFunctions($version);
        $function = $functions['readValue'];
        $function['value'] = 11;
        $receiver = new ScriptObject(['value' => 22]);
        $other = new ScriptObject(['value' => 33]);
        $bound = $function->bindTo($receiver);
        $rebound = $bound->bindTo($other);

        $this->assertNotSame($function, $bound);
        $this->assertSame($function['prototype'], $bound['prototype']);
        $this->assertSame(11, $function());
        $this->assertSame(22, $bound());
        $this->assertSame(33, $rebound());
        $this->assertSame(33, $bound->call($other));
        $this->assertSame(33, $bound->apply($other, []));
        $this->assertSame(22, $bound());
    }

    public static function provideVersions(): array
    {
        return ['DefineFunction' => [1], 'DefineFunction2' => [2]];
    }

    #[Test]
    #[DataProvider('provideVersions')]
    public function globalsStayLiveAndConstantsStayCaptured(int $version): void
    {
        [$state, $functions] = $this->loadFunctions($version);
        $state->variables['captured'] = new ScriptString('updated');
        $state->constants = [];

        $result = $functions['probe']->call(new ScriptObject(), 2, 3);

        $this->assertSame('updated', TypeUtils::toPhp($result['captured']));
        $this->assertSame('constant-from-definition', TypeUtils::toPhp($result['literal']));
        $this->assertSame([], $state->constants);
    }

    #[Test]
    #[DataProvider('provideVersions')]
    public function consecutiveCallsHaveIndependentArguments(int $version): void
    {
        [, $functions] = $this->loadFunctions($version);
        $receiver = new ScriptObject();
        $first = $functions['probe']->call($receiver, 2, 3);
        $second = $functions['probe']->call($receiver);

        $this->assertSame(2, $first['first']);
        $this->assertSame(3, $first['second']);
        $this->assertNull($second['first']);
        $this->assertNull($second['second']);
        $this->assertNotSame($first['args'], $second['args']);
        $this->assertSame([2, 3], TypeUtils::toPhp($first['args']));
        $this->assertSame([], TypeUtils::toPhp($second['args']));
    }

    #[Test]
    #[DataProvider('provideVersions')]
    public function missingReturnYieldsNull(int $version): void
    {
        [, $functions] = $this->loadFunctions($version);
        $receiver = new ScriptObject();

        $this->assertNull($functions['noReturn']->call($receiver));
        $this->assertSame(23, $receiver['value']);
    }

    #[Test]
    #[DataProvider('provideConstruction')]
    public function constructorIgnoresReturnValue(int $version, string $method): void
    {
        [, $functions] = $this->loadFunctions($version);
        $ctor = $functions[$method];
        $ctor['prototype']['marker'] = 77;
        $ctor['staticValue'] = 99;
        $receiver = new ScriptObject(['value' => 100]);
        $bound = $ctor->bindTo($receiver);

        $first = $bound->new(11);
        $second = $bound->new(22);

        $this->assertInstanceOf(ScriptObject::class, $first);
        $this->assertNotSame($first, $second);
        $this->assertNotSame($first, $ctor['prototype']);
        $this->assertSame(11, $first['value']);
        $this->assertSame(22, $second['value']);
        $this->assertTrue($first['initialized']);
        $this->assertSame(77, $first['marker']);
        $this->assertSame(100, $receiver['value']);
        $this->assertArrayNotHasKey('replacement', iterator_to_array($first));
        $this->assertArrayNotHasKey('staticValue', iterator_to_array($first));
        $this->assertArrayNotHasKey('initialized', iterator_to_array($ctor['prototype']));
    }

    public static function provideConstruction(): array
    {
        return [
            'DefineFunction primitive return' => [1, 'returnPrimitive'],
            'DefineFunction object return' => [1, 'returnObject'],
            'DefineFunction2 primitive return' => [2, 'returnPrimitive'],
            'DefineFunction2 object return' => [2, 'returnObject'],
        ];
    }

    #[Test]
    #[DataProvider('provideVersions')]
    public function instantiateBindsMethodsAndSharesNestedObjects(int $version): void
    {
        [, $functions] = $this->loadFunctions($version);
        $ctor = $functions['returnObject'];
        $shared = new ScriptObject(['counter' => 0]);
        $ctor['prototype']['value'] = 42;
        $ctor['prototype']['shared'] = $shared;
        $ctor['prototype']['readValue'] = $functions['readValue'];

        $first = $ctor->instantiate();
        $second = $ctor->instantiate();
        $first['value'] = 11;
        $first['shared']['counter'] = 1;

        $this->assertNotSame($first, $second);
        $this->assertNotSame($first, $ctor['prototype']);
        $this->assertArrayNotHasKey('initialized', iterator_to_array($first));
        $this->assertSame(11, $first['readValue']());
        $this->assertSame(42, $second['readValue']());
        $this->assertSame(42, $ctor['prototype']['value']);
        $this->assertSame($shared, $first['shared']);
        $this->assertSame($shared, $second['shared']);
        $this->assertSame(1, $second['shared']['counter']);
    }

    #[Test]
    #[DataProvider('provideVersions')]
    public function instantiateWithoutPrototype(int $version): void
    {
        [, $functions] = $this->loadFunctions($version);
        $ctor = $functions['returnObject'];
        unset($ctor['prototype']);

        $instance = $ctor->instantiate();

        $this->assertInstanceOf(ScriptObject::class, $instance);
        $this->assertSame([], iterator_to_array($instance));
    }

    #[Test]
    public function setInterfacesReplacesAndClearsMetadata(): void
    {
        $state = new State();
        $definition = new DefineFunctionData('', [], 0);
        $function = new ScriptFunction($definition, [], $state, new Processor());
        $first = new ScriptFunction($definition, [], $state, new Processor());
        $second = new ScriptFunction($definition, [], $state, new Processor());
        $interfaces = new \ReflectionProperty(ScriptFunction::class, 'interfaces');

        $this->assertSame([], $interfaces->getValue($function));
        $function->setInterfaces($first, $second);
        $this->assertSame([$first, $second], $interfaces->getValue($function));
        $function->setInterfaces($second);
        $this->assertSame([$second], $interfaces->getValue($function));
        $function->setInterfaces();
        $this->assertSame([], $interfaces->getValue($function));
    }

    private function function2State(array $flags, array $arguments, array $parameters = [], array $registers = []): array
    {
        $root = new State();
        $root->variables['captured'] = 42;
        $root->constants = ['captured-constant'];
        $receiver = new ScriptObject();
        $super = new ScriptObject(['marker' => 77]);
        $definition = new DefineFunction2Data(
            name: '',
            registerCount: 8,
            preloadParentFlag: false,
            preloadRootFlag: false,
            suppressSuperFlag: $flags['suppressSuper'] ?? false,
            preloadSuperFlag: $flags['preloadSuper'] ?? false,
            suppressArgumentsFlag: $flags['suppressArguments'] ?? false,
            preloadArgumentsFlag: $flags['preloadArguments'] ?? false,
            suppressThisFlag: $flags['suppressThis'] ?? false,
            preloadThisFlag: $flags['preloadThis'] ?? false,
            preloadGlobalFlag: $flags['preloadGlobal'] ?? false,
            parameters: $parameters,
            registers: $registers,
            codeSize: 0,
        );
        $function = new ScriptFunction($definition, [], $root, new Processor());
        $function['prototype']['__proto__'] = $super;

        // Inspect activation state directly for flag combinations compilers rarely emit.
        $state = new \ReflectionMethod(ScriptFunction::class, 'createState')->invoke($function, $receiver, $arguments);

        return [$state, $receiver, $super, $root];
    }

    #[Test]
    #[DataProvider('provideFunction2Flags')]
    public function function2Flags(array $flags, array $expectedRegisters): void
    {
        [$state, $receiver, $super, $root] = $this->function2State($flags, [2, 3]);

        foreach (['this' => $receiver, 'super' => $super] as $name => $expected) {
            if ($flags['suppress'.ucfirst($name)] ?? false) {
                $this->assertArrayNotHasKey($name, $state->variables);
            } else {
                $this->assertSame($expected, $state->variables[$name]);
            }
        }

        if ($flags['suppressArguments'] ?? false) {
            $this->assertArrayNotHasKey('arguments', $state->variables);
        } else {
            $this->assertInstanceOf(ScriptArray::class, $state->variables['arguments']);
            $this->assertSame([2, 3], TypeUtils::toPhp($state->variables['arguments']));
        }

        $this->assertNull($state->registers[0]);

        foreach ($expectedRegisters as $register => $name) {
            $value = $state->registers[$register];

            if ($name === 'this') {
                $this->assertSame($receiver, $value, 'this register');
            } elseif ($name === 'super') {
                $this->assertSame($super, $value, 'super register');
            } elseif ($name === 'arguments') {
                $this->assertInstanceOf(ScriptArray::class, $value);
                $this->assertSame([2, 3], TypeUtils::toPhp($value));
                $this->assertSame($state->variables['arguments'], $value, 'arguments must refer to the same object');
            } else {
                $this->assertInstanceOf(GlobalObject::class, $value);
                $this->assertSame(42, $value->captured);
                $value->captured = 99;
                $this->assertSame(99, $root->variables['captured']);
            }
        }

        $this->assertNull($state->registers[7]);
        $this->assertSame(['captured-constant'], $state->constants);
        $this->assertSame($root, $state->root());
        $this->assertSame([], $state->stack);
        $this->assertNull($state->return);
    }

    public static function provideFunction2Flags(): array
    {
        // Adobe's preload order is this, arguments, super, _root, _parent, _global.
        return [
            'default local variables' => [[], []],
            'suppress this' => [['suppressThis' => true], []],
            'suppress arguments' => [['suppressArguments' => true], []],
            'suppress super' => [['suppressSuper' => true], []],
            'suppress all optional variables' => [['suppressThis' => true, 'suppressArguments' => true, 'suppressSuper' => true], []],
            'preload this' => [['preloadThis' => true], [1 => 'this']],
            'preload arguments' => [['preloadArguments' => true], [1 => 'arguments']],
            'preload super' => [['preloadSuper' => true], [1 => 'super']],
            'preload global' => [['preloadGlobal' => true], [1 => 'global']],
            'preload this before arguments' => [['preloadThis' => true, 'preloadArguments' => true], [1 => 'this', 2 => 'arguments']],
            'preload this before super' => [['preloadThis' => true, 'preloadSuper' => true], [1 => 'this', 2 => 'super']],
            'preload arguments before super' => [['preloadArguments' => true, 'preloadSuper' => true], [1 => 'arguments', 2 => 'super']],
            'preload global after other values' => [['preloadThis' => true, 'preloadArguments' => true, 'preloadSuper' => true, 'preloadGlobal' => true], [1 => 'this', 2 => 'arguments', 3 => 'super', 4 => 'global']],
        ];
    }

    #[Test]
    #[DataProvider('provideFunction2Parameters')]
    public function function2Parameters(array $arguments): void
    {
        [$state] = $this->function2State([], $arguments, ['first', 'second', 'third'], [5, 0, 6]);

        $this->assertArrayNotHasKey('first', $state->variables);
        $this->assertArrayHasKey('second', $state->variables);
        $this->assertArrayNotHasKey('third', $state->variables);
        $this->assertSame($arguments[0] ?? null, TypeUtils::toPhp($state->registers[5]));
        $this->assertSame($arguments[1] ?? null, TypeUtils::toPhp($state->variables['second']));
        $this->assertSame($arguments[2] ?? null, TypeUtils::toPhp($state->registers[6]));
        $this->assertSame($arguments, TypeUtils::toPhp($state->variables['arguments']));
        $this->assertNull($state->registers[0]);

        if (isset($arguments[0]) && is_string($arguments[0])) {
            $this->assertInstanceOf(ScriptString::class, $state->registers[5]);
        }
    }

    public static function provideFunction2Parameters(): array
    {
        return [
            'parameters in registers and local variables' => [['hello', false, new ScriptObject(['value' => 42]), 99]],
            'missing arguments' => [[]],
            'null parameters' => [[null, null, null]],
        ];
    }
}
