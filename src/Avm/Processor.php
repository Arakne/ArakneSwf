<?php

/*
 * This file is part of Arakne-Swf.
 *
 * Arakne-Swf is free software: you can redistribute it and/or modify it under the terms of the GNU Lesser General Public License
 * as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.
 *
 * Arakne-Swf is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY;
 * without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 * See the GNU Lesser General Public License for more details.
 *
 * You should have received a copy of the GNU Lesser General Public License along with Arakne-Swf.
 * If not, see <https://www.gnu.org/licenses/>.
 *
 * Copyright (C) 2024 Vincent Quatrevieux (quatrevieux.vincent@gmail.com)
 */

declare(strict_types=1);

namespace Arakne\Swf\Avm;

use Arakne\Swf\Avm\Api\ScriptArray;
use Arakne\Swf\Avm\Api\ScriptFunction;
use Arakne\Swf\Avm\Api\ScriptObject;
use Arakne\Swf\Avm\Internal\GlobalObject;
use Arakne\Swf\Avm\Internal\UnknownObject;
use Arakne\Swf\Parser\Structure\Action\ActionRecord;
use Arakne\Swf\Parser\Structure\Action\DefineFunction2Data;
use Arakne\Swf\Parser\Structure\Action\DefineFunctionData;
use Arakne\Swf\Parser\Structure\Action\Opcode;
use Arakne\Swf\Parser\Structure\Action\Type;
use Arakne\Swf\Parser\Structure\Action\Value;
use Exception;

use function array_key_exists;
use function array_key_first;
use function array_key_last;
use function array_pop;
use function array_reverse;
use function array_splice;
use function assert;
use function count;
use function fdiv;
use function fmod;
use function is_array;
use function is_callable;
use function is_float;
use function is_int;
use function is_integer;
use function is_object;
use function is_string;
use function method_exists;

/**
 * Execute the parsed AVM bytecode.
 * This class is stateless, so the state must be passed as argument.
 */
final readonly class Processor
{
    public function __construct(
        /**
         * Allow to call methods or functions.
         * If false, the processor will always return null for method calls, without executing them.
         */
        private bool $allowFunctionCall = true,
    ) {}

    /**
     * Run the given actions and return the final state.
     *
     * @param list<ActionRecord> $actions
     * @param State|null $state
     *
     * @return State
     */
    public function run(array $actions, ?State $state = null): State
    {
        $state ??= new State();

        $actionsByOffset = [];

        foreach ($actions as $action) {
            $actionsByOffset[$action->offset] = $action;
        }

        $state->actions = $actionsByOffset;
        $state->instructionOffset = array_key_first($actionsByOffset) ?? 0;

        for (;;) {
            $action = $actionsByOffset[$state->instructionOffset] ?? null;

            if ($action === null) {
                break;
            }

            $this->execute($state, $action);
            $state->instructionOffset += $action->size;
        }

        return $state;
    }

    /**
     * Execute a single instruction.
     *
     * @param State $state The current state.
     * @param ActionRecord $action The action to execute.
     *
     * @return void
     * @throws Exception
     */
    public function execute(State $state, ActionRecord $action): void
    {
        match ($action->opcode) {
            Opcode::ActionConstantPool =>
                /* @phpstan-ignore assign.propertyType */
                $state->constants = $action->data,
            Opcode::ActionPush =>
                /** @phpstan-ignore argument.unpackNonIterable, argument.type */
                array_push($state->stack, ...self::toPhpValues($state, ...$action->data)),
            Opcode::ActionPushDuplicate => $state->stack[] = $state->stack[array_key_last($state->stack)],
            Opcode::ActionStoreRegister => $state->registers[$action->data] = $state->stack[array_key_last($state->stack)],
            Opcode::ActionReturn => $this->return($state),
            Opcode::ActionSetVariable => $this->setVariable($state),
            Opcode::ActionGetVariable => $this->getVariable($state),
            Opcode::ActionGetMember => $this->getMember($state),
            Opcode::ActionCallMethod => $this->callMethod($state),
            Opcode::ActionPop => array_pop($state->stack),
            Opcode::ActionNewObject => $this->newObject($state),
            Opcode::ActionNewMethod => $this->newMethod($state),
            Opcode::ActionInitObject => $this->initObject($state),
            Opcode::ActionInitArray => $this->initArray($state),
            Opcode::ActionSetMember => $this->setMember($state),
            Opcode::ActionToString => $this->toString($state),
            Opcode::ActionToNumber => $this->toNumber($state),
            Opcode::ActionCallFunction => $this->callFunction($state),
            Opcode::ActionAdd => $this->add($state),
            Opcode::ActionAdd2 => $this->add2($state),
            Opcode::ActionDecrement => $this->decrement($state),
            Opcode::ActionIncrement => $this->increment($state),
            Opcode::ActionStringAdd => $this->stringAdd($state),
            Opcode::ActionSubtract => $this->subtract($state),
            Opcode::ActionDivide => $this->divide($state),
            Opcode::ActionModulo => $this->modulo($state),
            Opcode::ActionMultiply => $this->multiply($state),
            Opcode::ActionBitRShift => $this->rightShift($state),
            Opcode::ActionBitURShift => $this->unsignedRightShift($state),
            Opcode::ActionBitLShift => $this->leftShift($state),
            Opcode::ActionBitOr => $this->bitOr($state),
            Opcode::ActionBitXor => $this->bitXor($state),
            Opcode::ActionBitAnd => $this->bitAnd($state),
            Opcode::ActionIf => $this->if($state, $action->data),
            Opcode::ActionJump => $this->jump($state, $action->data),
            Opcode::ActionDefineFunction, Opcode::ActionDefineFunction2 => $this->defineFunction($state, $action->data),
            Opcode::ActionExtends => $this->extends($state),
            Opcode::ActionImplementsOp => $this->implements($state),
            Opcode::ActionLess2 => $this->less2($state),
            Opcode::ActionEquals2 => $this->equals2($state),
            Opcode::ActionNot => $this->not($state),
            Opcode::Null => null,
            default => throw new \Exception('Unknown action: '.$action->opcode->name.' '.json_encode($action).' Stack: '.json_encode($state->stack)),
        };
    }

    /**
     * Parse ActionScript value to PHP value.
     *
     * @param State $state
     * @param Value ...$values
     *
     * @return list<mixed>
     */
    public static function toPhpValues(State $state, Value ...$values): array
    {
        $parsed = [];

        foreach ($values as $value) {
            $parsed[] = match ($value->type) {
                Type::Constant8, Type::Constant16 => $state->constants[(int) $value->value],
                Type::Register => $state->registers[(int) $value->value],
                default => $value->value,
            };
        }

        return $parsed;
    }

    private function setVariable(State $state): void
    {
        $value = array_pop($state->stack);
        $name = (string) array_pop($state->stack);

        $state->variables[$name] = TypeUtils::toScript($value);
    }

    private function getVariable(State $state): void
    {
        $index = count($state->stack) - 1;
        assert($index >= 0);

        $varName = $state->stack[$index];
        assert(is_string($varName) || is_integer($varName));

        $state->stack[$index] = $this->getVariableValue($state, $varName);
    }

    private function getMember(State $state): void
    {
        $propertyName = array_pop($state->stack);
        assert(is_string($propertyName) || is_int($propertyName));
        $scriptObject = TypeUtils::toScript(array_pop($state->stack));

        if ($scriptObject === null) {
            $state->stack[] = null;
            return;
        }

        if (is_array($scriptObject) || ($scriptObject instanceof ScriptArray && is_int($propertyName))) {
            $state->stack[] = $scriptObject[$propertyName] ?? null;
            return;
        }

        $state->stack[] = $scriptObject->$propertyName ?? null;
    }

    private function callMethod(State $state): void
    {
        $methodName = (string) array_pop($state->stack);
        $scriptObject = TypeUtils::toScript(array_pop($state->stack));
        $argumentCount = (int) array_pop($state->stack);
        $args = $argumentCount > 0 ? array_splice($state->stack, -$argumentCount) : [];

        if (!$this->allowFunctionCall) {
            $state->stack[] = null;
            return;
        }

        if (!is_object($scriptObject)) {
            $state->stack[] = null;
            return;
        }

        if (!method_exists($scriptObject, $methodName) && isset($scriptObject->$methodName) && is_callable($scriptObject->$methodName)) {
            $function = $scriptObject->$methodName;

            if ($function instanceof ScriptFunction) {
                $state->stack[] = $function->apply($scriptObject, array_reverse($args));
            } else {
                $state->stack[] = $function(...array_reverse($args));
            }

            return;
        }

        if (!method_exists($scriptObject, $methodName)) {
            $state->stack[] = null;
            return;
        }

        $state->stack[] = $scriptObject->$methodName(...array_reverse($args));
    }

    private function newObject(State $state): void
    {
        $type = (string) array_pop($state->stack);
        $argumentCount = (int) array_pop($state->stack);
        $args = $argumentCount > 0 ? array_reverse(array_splice($state->stack, -$argumentCount)) : [];

        $ctor = $this->getVariableValue($state, $type);

        if ($ctor instanceof ScriptFunction) {
            $state->stack[] = $this->allowFunctionCall ? $ctor->new(...$args) : $ctor->instantiate();
            return;
        }

        $state->stack[] = match ($type) {
            'Object' => new ScriptObject(),
            'Array' => new ScriptArray(...$args),
            default => new UnknownObject($type, $args),
        };
    }

    /**
     * Create a new instance from a constructor stored as static method
     *
     * @param State $state
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/new-method/
     */
    private function newMethod(State $state): void
    {
        $methodName = (string) array_pop($state->stack);
        $object = array_pop($state->stack);
        $argumentCount = (int) array_pop($state->stack);
        $args = $argumentCount > 0 ? array_reverse(array_splice($state->stack, -$argumentCount)) : [];

        if ($methodName === '') {
            $ctor = $object;
        } else {
            $ctor = $object[$methodName] ?? null;
        }

        if (!$ctor instanceof ScriptFunction) {
            $state->stack[] = new UnknownObject($methodName, $args);
            return;
        }

        $state->stack[] = $this->allowFunctionCall ? $ctor->new(...$args) : $ctor->instantiate();
    }

    private function initObject(State $state): void
    {
        $propertiesCount = (int) array_pop($state->stack);
        $args = $propertiesCount > 0 ? array_splice($state->stack, -$propertiesCount * 2) : [];
        $properties = [];

        for ($i = 2 * $propertiesCount - 2; $i >= 0; $i -= 2) {
            $key = $args[$i];
            $value = $args[$i + 1];

            assert(is_string($key) || is_int($key));
            $properties[$key] = $value;
        }

        $state->stack[] = new ScriptObject($properties);
    }

    private function initArray(State $state): void
    {
        $size = (int) array_pop($state->stack);
        $values = $size > 0 ? array_reverse(array_splice($state->stack, -$size)) : [];

        $state->stack[] = $values;
    }

    private function setMember(State $state): void
    {
        $value = array_pop($state->stack);
        $propertyName = array_pop($state->stack);
        $scriptObject = array_pop($state->stack);

        if ($scriptObject === null) {
            return;
        }

        // Float that is an integer: use it as an int
        if (is_float($propertyName) && (int) $propertyName == $propertyName) {
            $propertyName = (int) $propertyName;
        }

        if (!is_int($propertyName)) {
            $propertyName = (string) $propertyName;
        }

        if ($scriptObject instanceof ScriptArray) {
            $scriptObject[$propertyName] = $value;
            return;
        }

        $scriptObject->$propertyName = $value;
    }

    private function toString(State $state): void
    {
        $index = count($state->stack) - 1;
        assert($index >= 0);
        // @phpstan-ignore assign.propertyType
        $state->stack[$index] = (string) ($state->stack[$index] ?? null);
    }

    private function toNumber(State $state): void
    {
        $index = count($state->stack) - 1;
        assert($index >= 0);
        // @phpstan-ignore assign.propertyType
        $state->stack[$index] = (float) ($state->stack[$index] ?? null);
    }

    private function callFunction(State $state): void
    {
        $functionName = (string) array_pop($state->stack);
        $argumentCount = (int) array_pop($state->stack);
        $args = $argumentCount > 0 ? array_reverse(array_splice($state->stack, -$argumentCount)) : [];

        $state->stack[] = match ($functionName) {
            'Boolean' => (bool) $args[0],
            'String' => (string) $args[0],
            'Number' => (float) $args[0],
            'ASSetPropFlags' => null,
            default => $this->callCustomFunction($state, $functionName, $args),
        };
    }

    /**
     * @param State $state
     * @param string $functionName
     * @param list<mixed> $args
     *
     * @return mixed
     * @throws Exception
     */
    private function callCustomFunction(State $state, string $functionName, array $args): mixed
    {
        if (!$this->allowFunctionCall) {
            return null;
        }

        $function = $state->functions[$functionName] ?? null;

        if (!$function) {
            throw new Exception('Unknown function: '.$functionName);
        }

        return $function(...$args);
    }

    /**
     * Perform legacy ActionAdd
     * This operator only works on numeric values, so operands will be cast to numeric before performing the add
     *
     * @param State $state
     * @return void
     */
    private function add(State $state): void
    {
        $b = array_pop($state->stack);
        $a = array_pop($state->stack);

        if (!is_int($a) && !is_float($a)) {
            $a = (float) $a;
        }

        if (!is_int($b) && !is_float($b)) {
            $b = (float) $b;
        }

        $state->stack[] = $a + $b;
    }

    /**
     * Perform ActionAdd2 following ECMA-262
     * The performed operation differ depending on the operand types
     *
     * @param State $state
     * @return void
     *
     * @see https://262.ecma-international.org/6.0/#sec-addition-operator-plus
     */
    private function add2(State $state): void
    {
        $b = TypeUtils::toPrimitive(array_pop($state->stack));
        $a = TypeUtils::toPrimitive(array_pop($state->stack));

        if (is_string($a) || is_string($b)) {
            $state->stack[] = TypeUtils::toString($a) . TypeUtils::toString($b);
        } elseif ($a === null || $b === null) {
            $state->stack[] = NAN;
        } else {
            $state->stack[] = $a + $b;
        }
    }

    /**
     * Perform ActionDecrement
     *
     * @param State $state
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/decrement/
     */
    private function decrement(State $state): void
    {
        $index = array_key_last($state->stack);
        $value = TypeUtils::toNumeric($state->stack[$index]);
        $state->stack[$index] = $value - 1;
    }

    /**
     * Perform ActionIncrement
     *
     * @param State $state
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/increment/
     */
    private function increment(State $state): void
    {
        $index = array_key_last($state->stack);
        $value = TypeUtils::toNumeric($state->stack[$index]);
        $state->stack[$index] = $value + 1;
    }

    /**
     * Perform legacy ActionStringAdd
     *
     * @param State $state
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/string-add/
     */
    private function stringAdd(State $state): void
    {
        $b = TypeUtils::toString(array_pop($state->stack));
        $a = TypeUtils::toString(array_pop($state->stack));

        $state->stack[] = $a . $b;
    }

    /**
     * Perform ActionSubtract
     *
     * @param State $state
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/subtract/
     */
    private function subtract(State $state): void
    {
        $b = TypeUtils::toNumeric(array_pop($state->stack));
        $a = TypeUtils::toNumeric(array_pop($state->stack));

        $state->stack[] = $a - $b;
    }

    /**
     * Perform ActionDivide
     *
     * @param State $state
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/divide/
     */
    private function divide(State $state): void
    {
        $a = TypeUtils::toNumeric(array_pop($state->stack));

        $index = array_key_last($state->stack);
        $b = TypeUtils::toNumeric($state->stack[$index]);

        // This is the SWF >= 5 behavior. For SWF <= 4 #ERROR# should be set instead of NaN in case of error.
        $state->stack[$index] = fdiv($b, $a);
    }

    /**
     * Perform ActionMultiply
     *
     * @param State $state
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/multiply/
     */
    private function multiply(State $state): void
    {
        $a = TypeUtils::toNumeric(array_pop($state->stack));

        $index = array_key_last($state->stack);
        $b = TypeUtils::toNumeric($state->stack[$index]);

        $state->stack[$index] = $a * $b;
    }

    /**
     * Perform ActionModulo
     *
     * @param State $state
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/modulo/
     */
    private function modulo(State $state): void
    {
        $x = TypeUtils::toNumeric(array_pop($state->stack));

        $index = array_key_last($state->stack);
        $y = TypeUtils::toNumeric($state->stack[$index]);

        if (is_int($x) && is_int($y)) {
            $state->stack[$index] = $x === 0 ? NAN : $y % $x;
        } else {
            $state->stack[$index] = fmod($y, $x);
        }
    }

    /**
     * Perform ActionBitRShift
     *
     * @param State $state
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/bit-r-shift/
     */
    private function rightShift(State $state): void
    {
        $shift = ((int) array_pop($state->stack)) & 31;

        $index = array_key_last($state->stack);
        $value = (((int) $state->stack[$index]) << 32) >> 32;

        $state->stack[$index] = $value >> $shift;
    }

    /**
     * Perform ActionBitURShift
     *
     * @param State $state
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/bit-u-r-shift/
     */
    private function unsignedRightShift(State $state): void
    {
        $shift = ((int) array_pop($state->stack)) & 31;

        $index = array_key_last($state->stack);
        $value = (((int) $state->stack[$index]) << 32) >> 32;

        $state->stack[$index] = $shift === 0 ? $value : ($value & 0xFFFFFFFF) >> $shift;
    }

    /**
     * Perform ActionBitLShift
     *
     * @param State $state
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/bit-l-shift/
     */
    private function leftShift(State $state): void
    {
        $shift = ((int) array_pop($state->stack)) & 31;

        $index = array_key_last($state->stack);
        $value = ((int) $state->stack[$index]) << $shift;

        // AVM1 shifts use signed 32-bit integers, even on a 64-bit PHP runtime.
        $state->stack[$index] = ($value << 32) >> 32;
    }

    /**
     * Perform ActionBitOr
     *
     * @param State $state
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/bit-or/
     */
    private function bitOr(State $state): void
    {
        $arg1 = (int) array_pop($state->stack);

        $index = array_key_last($state->stack);
        $value = ((int) $state->stack[$index]) | $arg1;
        $value = ($value << 32) >> 32;

        $state->stack[$index] = $value;
    }

    /**
     * Perform ActionBitXor
     *
     * @param State $state
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/bit-xor/
     */
    private function bitXor(State $state): void
    {
        $arg1 = (int) array_pop($state->stack);

        $index = array_key_last($state->stack);
        $value = ((int) $state->stack[$index]) ^ $arg1;
        $value = ($value << 32) >> 32;

        $state->stack[$index] = $value;
    }

    /**
     * Perform ActionBitAnd
     *
     * @param State $state
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/bit-and/
     */
    private function bitAnd(State $state): void
    {
        $arg1 = (int) array_pop($state->stack);

        $index = array_key_last($state->stack);
        $value = ((int) $state->stack[$index]) & $arg1;
        $value = ($value << 32) >> 32;

        $state->stack[$index] = $value;
    }

    /**
     * Perform ActionNot
     *
     * @param State $state
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/not/
     */
    private function not(State $state): void
    {
        $index = array_key_last($state->stack);
        $state->stack[$index] = !TypeUtils::toBoolean($state->stack[$index]);
    }

    /**
     * Perform ActionIf
     *
     * @param State $state
     * @param int $branchOffset
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/if/
     */
    private function if(State $state, int $branchOffset): void
    {
        $value = array_pop($state->stack);

        if (TypeUtils::toBoolean($value)) {
            $state->instructionOffset += $branchOffset;
        }
    }

    /**
     * Perform ActionJump
     *
     * @param State $state
     * @param int $offset
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/jump/
     */
    private function jump(State $state, int $offset): void
    {
        $state->instructionOffset += $offset;
    }

    /**
     * Perform ActionDefineFunction and ActionDefineFunction2
     *
     * @param State $state
     * @param DefineFunctionData $data
     *
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/define-function/
     * @see https://open-flash.github.io/documentation/avm1/actions/define-function2/
     */
    private function defineFunction(State $state, DefineFunctionData|DefineFunction2Data $data): void
    {
        $end = null;
        $body = [];

        foreach ($state->actions as $offset => $action) {
            if ($offset <= $state->instructionOffset) {
                continue;
            }

            $end ??= $offset + $data->codeSize;

            if ($offset >= $end) {
                break;
            }

            $body[] = $action;
        }

        $function = new ScriptFunction($data, $body, $state, $this);
        $state->instructionOffset += $data->codeSize;

        if ($data->name === '') {
            $state->stack[] = $function;
        } else {
            $state->functions[$data->name] = $state->variables[$data->name] = $function;
        }
    }

    /**
     * Perform ActionExtends
     *
     * @param State $state
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/extends/
     */
    private function extends(State $state): void
    {
        $parentCtor = array_pop($state->stack) ?? new ScriptFunction(new DefineFunctionData('', [], 0), [], $state, $this); // For now, assume that a null value is "Object" constructor
        $currentCtor = array_pop($state->stack);

        $prototype = $currentCtor['prototype'] = new ScriptObject();
        $prototype['__proto__'] = $parentCtor['prototype'] ?? new ScriptObject();
        $prototype['__constructor__'] = $parentCtor;
    }

    /**
     * Perform ActionImplementsOp
     *
     * @param State $state
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/implements-op/
     */
    private function implements(State $state): void
    {
        $ctor = array_pop($state->stack);
        $count = (int) array_pop($state->stack);

        if ($count < 1) {
            return;
        }

        $interfaces = array_splice($state->stack, -$count);

        if ($ctor instanceof ScriptFunction && isset($ctor['prototype'])) {
            $ctor->setInterfaces(...$interfaces);
        }
    }

    /**
     * Perform ActionLess2
     *
     * @param State $state
     * @return void
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/less2/
     */
    private function less2(State $state): void
    {
        $arg1 = array_pop($state->stack);

        $index = array_key_last($state->stack);
        $state->stack[$index] = Comparator::lessThan($state->stack[$index], $arg1);
    }

    /**
     * Perform ActionEquals2 using the SWF 7+ equality rules.
     *
     * @see https://open-flash.github.io/documentation/avm1/actions/equals2/
     */
    private function equals2(State $state): void
    {
        $b = array_pop($state->stack);
        $a = array_pop($state->stack);

        $state->stack[] = Comparator::equals($a, $b);
    }

    /**
     * Perform ActionReturn
     *
     * @param State $state
     * @return void
     */
    private function return(State $state): void
    {
        $state->return = array_pop($state->stack);
        $state->instructionOffset = array_key_last($state->actions);
    }

    private function getVariableValue(State $state, string $varName): mixed
    {
        $context = $state;

        for (;;) {
            if (array_key_exists($varName, $context->variables)) {
                return $context->variables[$varName];
            }

            if ($context->parent === null) {
                break;
            }

            $context = $context->parent;
        }

        if ($varName === '_global') {
            return $context->variables['_global'] = new GlobalObject($context);
        }

        return null;
    }
}
