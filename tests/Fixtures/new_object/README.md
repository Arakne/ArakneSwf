# NewObject fixture

Compile from this directory with MTASC 1.15:

```sh
mtasc -version 7 -header 1:1:50 -swf ../new_object.swf NewObjectFixture.as
```

The entry points instantiate the custom AS2 class `NewObjectValue`, without
a namespace, using `ActionNewObject` with two arguments or no arguments.
The constructor initializes instance fields; `getFirst` exercises an instance
method defined on the class prototype.
