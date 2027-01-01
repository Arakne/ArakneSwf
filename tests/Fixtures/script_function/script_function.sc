.flash filename="../script_function.swf" bbox=1x1 fps=50 version=7
.frame 1
    .action:
        probe = function(first, second) {
            return {receiver: this, first: first, second: second,
                args: arguments, captured: _global.captured,
                literal: "constant-from-definition"};
        };
        readValue = function() {
            return this.value;
        };
        returnPrimitive = function(first) {
            this.value = first;
            this.initialized = true;
            return 42;
        };
        returnObject = function(first) {
            this.value = first;
            this.initialized = true;
            return {replacement: true};
        };
        noReturn = function() {
            this.value = 23;
        };
    .end
.end
