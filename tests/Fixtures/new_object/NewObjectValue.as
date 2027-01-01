class NewObjectValue {
    var first;
    var second;
    var argumentCount:Number;
    var initialized:Boolean;

    function NewObjectValue(first, second) {
        this.first = first;
        this.second = second;
        this.argumentCount = arguments.length;
        this.initialized = true;
    }

    function getFirst() {
        return this.first;
    }
}
