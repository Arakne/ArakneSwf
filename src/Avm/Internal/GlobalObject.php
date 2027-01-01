<?php

namespace Arakne\Swf\Avm\Internal;

use Arakne\Swf\Avm\State;

/**
 * Emulate the `_global` variable object
 * The state passed on the constructor must be the root state to match the actual behavior.
 */
final class GlobalObject
{
    public function __construct(
        private readonly State $state,
    ) {}

    public function __isset(string $name): bool
    {
        return isset($this->state->variables[$name]);
    }

    public function __get(string $name): mixed
    {
        return $this->state->variables[$name] ?? null;
    }

    public function __set(string $name, mixed $value): void
    {
        $this->state->variables[$name] = $value;
    }
}
