<?php

namespace Arakne\Swf\Avm\Api;

use Arakne\Swf\Avm\Internal\GlobalObject;
use Arakne\Swf\Avm\Processor;
use Arakne\Swf\Avm\State;
use Arakne\Swf\Avm\TypeUtils;
use Arakne\Swf\Parser\Structure\Action\ActionRecord;
use Arakne\Swf\Parser\Structure\Action\DefineFunction2Data;
use Arakne\Swf\Parser\Structure\Action\DefineFunctionData;

use function array_fill;

/**
 * AVM1 Function class
 * This is also used as Constructor/pseudo class
 */
final class ScriptFunction extends ScriptObject
{
    /**
     * @var list<ScriptFunction>
     */
    private array $interfaces = [];
    private readonly State $context;
    private ?object $bind = null;

    public function __construct(
        private readonly DefineFunctionData|DefineFunction2Data $definition,

        /**
         * Actions of the function, indexed by offset
         *
         * @var array<int, ActionRecord>
         */
        private readonly array $body,
        State $context,
        private readonly Processor $processor,
    ) {
        parent::__construct(className: 'Function');

        $this->context = new State($context);
        $this->context->constants = $context->constants;

        $this['prototype'] = new ScriptObject();
    }

    /**
     * Change the `this` value of the method
     *
     * Note: this is not standard on AS2, but allows to use AVM1 object directly from PHP runtime
     *
     * @param object $newThis
     * @return $this
     */
    public function bindTo(object $newThis): self
    {
        $function = clone $this;
        $function->bind = $newThis;

        return $function;
    }

    /**
     * Call the function/method with variadic arguments
     *
     * @param object $thisArg New `this`
     * @param mixed ...$args List of arguments
     *
     * @return mixed
     */
    public function call(object $thisArg, mixed ...$args): mixed
    {
        return $this->apply($thisArg, $args);
    }

    /**
     * Call the function/method with array arguments
     *
     * @param object $thisArg New `this`
     * @param list<mixed> $args Arguments
     *
     * @return mixed
     */
    public function apply(object $thisArg, array $args): mixed
    {
        $state = $this->createState($thisArg, $args);

        $this->processor->run($this->body, $state);

        return $state->return;
    }

    public function __invoke(mixed ...$arguments): mixed
    {
        return $this->apply($this->bind ?? $this, $arguments);
    }

    /**
     * Call the function as constructor instead of simple call
     *
     * @param mixed ...$arguments Constructor arguments
     * @return object The newly created instance
     */
    public function new(mixed ...$arguments): object
    {
        $object = $this->instantiate();

        $this->call($object, ...$arguments);

        return $object;
    }

    /**
     * Instantiate the object without calling the constructor
     *
     * @return object The newly created instance
     */
    public function instantiate(): object
    {
        // @todo set interfaces
        $object = isset($this['prototype']) ? clone $this['prototype'] : new ScriptObject();

        foreach ($object as $name => $value) {
            if ($value instanceof self) {
                $object[$name] = $value->bindTo($object);
            }
        }

        return $object;
    }

    /**
     * Define interfaces of the class (when used as constructor)
     *
     * @param ScriptFunction ...$interfaces
     * @internal
     */
    public function setInterfaces(ScriptFunction ...$interfaces): void
    {
        $this->interfaces = $interfaces;
    }

    private function createState(mixed $thisArg, array $arguments): State
    {
        $state = new State($this->context);
        $state->constants = $this->context->constants;

        if ($this->definition instanceof DefineFunction2Data) {
            $state->registers = array_fill(0, $this->definition->registerCount, null);

            foreach ($this->definition->registers as $index => $register) {
                if ($register !== 0) {
                    $state->registers[$register] = TypeUtils::toScript($arguments[$index] ?? null);
                } else {
                    $state->variables[$this->definition->parameters[$index]] = TypeUtils::toScript($arguments[$index] ?? null);
                }
            }

            // Load registers
            // The order is: this, arguments, super, _root, _parent, and _global
            // See: https://open-flash.github.io/documentation/avm1/actions/define-function2/#adobe-documentation
            $register = 1;

            if ($this->definition->preloadThisFlag) {
                $state->registers[$register++] = $thisArg;
            }

            $argsArr = null;
            if ($this->definition->preloadArgumentsFlag) {
                $state->registers[$register++] = $argsArr = ScriptArray::fromArray($arguments);
            }

            if ($this->definition->preloadSuperFlag && isset($this['prototype'])) {
                $state->registers[$register++] = $this['prototype']['__proto__'];
            }

            if ($this->definition->preloadRootFlag) {
                ++$register;
            }

            if ($this->definition->preloadParentFlag) {
                ++$register;
            }

            if ($this->definition->preloadGlobalFlag) {
                $state->registers[$register++] = new GlobalObject($this->context->root());
            }

            // Load local variables
            if (!$this->definition->suppressSuperFlag && isset($this['prototype'])) {
                $state->variables['super'] = $this['prototype']['__proto__'];
            }

            if (!$this->definition->suppressArgumentsFlag) {
                $state->variables['arguments'] = $argsArr ?? ScriptArray::fromArray($arguments);
            }

            if (!$this->definition->suppressThisFlag) {
                $state->variables['this'] = $thisArg;
            }
        } else {
            $state->variables['arguments'] = ScriptArray::fromArray($arguments);
            $state->variables['this'] = $thisArg;

            foreach ($this->definition->parameters as $index => $param) {
                $state->variables[$param] = TypeUtils::toScript($arguments[$index] ?? null);
            }
        }

        return $state;
    }
}
