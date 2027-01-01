class ExtendsChild extends ExtendsBase {
    static var constructorCalls:Number = 0;

    function ExtendsChild() {
        constructorCalls++;
    }

    function childMethod():Number {
        return 20;
    }
}
