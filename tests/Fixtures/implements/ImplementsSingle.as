class ImplementsSingle implements ImplementsFirst {
    static var constructorCalls:Number = 0;

    function ImplementsSingle() {
        constructorCalls++;
    }

    function first():Number {
        return 11;
    }
}
