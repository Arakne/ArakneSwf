# ScriptFunction fixtures

Compile from this directory:

```sh
swfc script_function.sc
mtasc -version 7 -header 1:1:50 -swf ../script_function2.swf ScriptFunctionFixture.as
```

SWF Tools 0.9.2 emits `DefineFunction` for `script_function.swf`.
MTASC 1.15 emits `DefineFunction2` for `script_function2.swf`.
Both expose equivalent function bodies for testing the PHP `ScriptFunction`
API: invocation, explicit receivers, arguments, captured globals and constants,
and ignored constructor return values.

Unit tests inspect activation state directly for parameter register assignments
and combinations of `preload`/`suppress` flags that these compilers rarely emit.
Register expectations follow Adobe's documented preload order:
https://open-flash.github.io/documentation/avm1/actions/define-function2/#adobe-documentation
