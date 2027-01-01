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

use Arakne\Swf\Parser\Structure\Action\ActionRecord;

/**
 * Store the current state of the AVM.
 */
final class State
{
    /**
     * Constants pool.
     *
     * @var array<int, string>
     */
    public array $constants = [];

    /**
     * The execution stack.
     *
     * @var list<mixed>
     */
    public array $stack = [];

    /**
     * Current global variables.
     *
     * @var array<string, mixed>
     */
    public array $variables = [];

    /**
     * Registers
     *
     * By default, 4 registers are present.
     * In the DefineFunction2 context, up to 256 registers can be defined.
     *
     * @var list<mixed>
     */
    public array $registers = [null, null, null, null];

    /**
     * Global functions.
     *
     * @var array<string, callable>
     */
    public array $functions = [];

    /**
     * Executed actions, indexed by there offsets
     *
     * @var array<int, ActionRecord>
     */
    public array $actions = [];

    /**
     * Offset (in bytes) of the instruction to execute
     *
     * @var int
     */
    public int $instructionOffset = 0;

    /**
     * The return value of the execution.
     * Will be filled by the ActionReturn p-code
     */
    public mixed $return = null;

    public function __construct(
        public readonly ?State $parent = null,
    ) {}

    public function root(): State
    {
        $state = $this;

        while ($state->parent !== null) {
            $state = $state->parent;
        }

        return $state;
    }
}
