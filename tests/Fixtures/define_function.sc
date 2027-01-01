.flash filename="define_function.swf" bbox=1x1 fps=50 version=7

# Each frame is an independent test scenario.
.frame 1
    .action:
        function combine(first, second) {
            body_executed = 1;
            return first * 10 + second;
        }
        after_definition = 99;
    .end

.frame 2
    .action:
        combine = function(first, second) {
            body_executed = 1;
            return first * 10 + second;
        };
        after_definition = 99;
    .end

.frame 3
    .action:
        function combine(first, second) {
            return first * 10 + second;
        }
        result = combine(left, right);
        after_call = 99;
    .end

.frame 4
    .action:
        holder = {};
        holder.combine = function(first, second) {
            return first * 10 + second;
        };
        result = holder.combine(left, right);
        after_call = 99;
    .end

.frame 5
    .action:
        holder = {};
        holder.answer = function() {
            return 42;
        };
        first_result = holder.answer();
        second_result = holder.answer();
        after_call = 99;
    .end

.frame 6
    .action:
        holder = {};
        holder.select = function() {
            if (choice) {
                return 11;
            }
            return 22;
        };
        result = holder.select();
        after_call = 99;
    .end

.frame 7
    .action:
        holder = {};
        holder.empty = function() {
        };
        result = holder.empty();
        after_call = 99;
    .end

.frame 8
    .action:
        holder = {base: 100};
        holder.getBase = function() {
            return this.base;
        };
        result = holder.getBase();
        after_call = 99;
    .end

.frame 9
    .action:
        holder = {};
        holder.countArgs = function() {
            return arguments.length;
        };
        result = holder.countArgs(left, right, 99);
        after_call = 99;
    .end

.frame 10
    .action:
        holder = {};
        holder.inner = function() {
            return 7;
        };
        holder.outer = function() {
            return holder.inner() + 3;
        };
        result = holder.outer();
        after_call = 99;
    .end

.frame 11
    .action:
        holder = {};
        holder.getSecond = function(first, second) {
            return second;
        };
        result = holder.getSecond(left);
        after_call = 99;
    .end
.end
