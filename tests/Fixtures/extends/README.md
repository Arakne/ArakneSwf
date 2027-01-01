# Extends fixture

Compile from this directory with MTASC 1.15:

```sh
mtasc -version 7 -header 1:1:50 -swf ../extends.swf ExtendsChild.as
```

The SWF contains the two AS2 class declarations, including ActionExtends, and
does not instantiate either class. Constructor counters expose accidental
constructor calls during inheritance setup.
