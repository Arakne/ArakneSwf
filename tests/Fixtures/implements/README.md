# ImplementsOp fixture

Compile from this directory with MTASC 1.15:

```sh
mtasc -version 7 -header 1:1:50 -swf ../implements.swf ImplementsFixture.as
```

The SWF declares two interfaces and classes implementing one or both interfaces.
Their initializers execute `ActionImplementsOp`; constructor counters detect
accidental constructor calls during interface registration.

The zero-interface stack test reuses a compiled `ActionImplementsOp` with an
empty operand list. MTASC does not emit this opcode for a class without an
`implements` clause.
