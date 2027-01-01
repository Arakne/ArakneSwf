class ExtendsBase {
    static var constructorCalls:Number = 0;

    function ExtendsBase() {
        constructorCalls++;
    }

    function inheritedMethod():Number {
        return 10;
    }
}
