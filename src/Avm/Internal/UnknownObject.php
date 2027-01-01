<?php

namespace Arakne\Swf\Avm\Internal;

use Arakne\Swf\Avm\Api\ScriptObject;

/**
 * Dummy class for unresolvable object instantiation
 */
final class UnknownObject extends ScriptObject
{
    public function __construct(
        /**
         * The requested class name
         */
        public readonly string $name,

        /**
         * Constructor arguments
         */
        public readonly array $arguments,
    ) {
        parent::__construct(className: $this->name);
    }
}
