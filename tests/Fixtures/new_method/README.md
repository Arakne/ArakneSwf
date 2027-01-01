# NewMethod fixture

Compile from this directory with MTASC 1.15:

```sh
mtasc -version 7 -header 1:1:50 -swf ../new_method.swf NewMethodFixture.as
```

The static entry points construct instances using named object members,
computed member names, and a constructor stored in a local variable.
They also exercise constructors without arguments, ignored return values,
and consecutive constructions.

The `namespaced`, `nestedNamespace`, and `namespacedWithoutArguments` entry
points instantiate real AS2 classes in `newmethod` and `newmethod.nested`.
Both packages contain a class named `Value`, with a distinct `origin` field
to check that qualified construction resolves the correct constructor.

The `missingMember`, `missingMemberWithoutArguments`, `missingComputedMember`,
`unavailableMember`, and `unavailableDirect` entry points exercise unresolved
or non-constructible constructor references. Tests check the interpreter's
`UnknownObject` fallback, including the requested name and constructor arguments.
