class newmethod.nested.Value {
    var first;
    var second;
    var argumentCount:Number;
    var origin:String;

    function Value(first, second) {
        this.first = first;
        this.second = second;
        this.argumentCount = arguments.length;
        this.origin = "newmethod.nested";
    }
}
