class ScriptFunctionFixture {
    var value;
    var initialized:Boolean;

    function probe(first, second):Object {
        return {receiver: this, first: first, second: second,
            args: arguments, captured: _global.captured,
            literal: "constant-from-definition"};
    }

    function readValue() {
        return this.value;
    }

    function returnPrimitive(first):Number {
        this.value = first;
        this.initialized = true;
        return 42;
    }

    function returnObject(first):Object {
        this.value = first;
        this.initialized = true;
        return {replacement: true};
    }

    function noReturn():Void {
        this.value = 23;
    }
}
