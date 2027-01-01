class ImplementsMultiple implements ImplementsFirst, ImplementsSecond {
    static var constructorCalls:Number = 0;

    function ImplementsMultiple() {
        constructorCalls++;
    }

    function first():Number {
        return 11;
    }

    function second():Number {
        return 22;
    }
}
