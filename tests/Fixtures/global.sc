.flash filename="global.swf" bbox=1x1 fps=50 version=7

# Compile with: swfc global.sc
# https://open-flash.github.io/mirrors/as2-language-reference/global_props.html
# Each frame independently exercises the global object.
.frame 1
    .action:
        result = _global.value;
        after_operations = 99;
    .end

.frame 2
    .action:
        _global.value = input;
        result = _global.value;
        after_operations = 99;
    .end

.frame 3
    .action:
        alias = _global;
        alias.value = input;
        result = _global.value;
        _global.other = 23;
        alias_result = alias.other;
        after_operations = 99;
    .end

.frame 4
    .action:
        function read(value) {
            _global.seenLocal = value;
            return _global.value;
        }
        result = read(input);
        after_operations = 99;
    .end

.frame 5
    .action:
        function write(value) {
            _global.value = value;
            return value;
        }
        result = write(input);
        after_operations = 99;
    .end

.frame 6
    .action:
        holder = {};
        function outer(value) {
            holder.inner = function(value) {
                _global.value = value;
                return _global.value;
            };
            return holder.inner(value);
        }
        result = outer(input);
        after_operations = 99;
    .end

.frame 7
    .action:
        _global.combine = function(first, second) {
            this.value = first;
            return second;
        };
        result = _global.combine(input, 23);
        after_operations = 99;
    .end

.frame 8
    .action:
        _global.value = input;
        holder = {};
        holder.read = function() {
            return value;
        };
        result = holder.read();
        after_operations = 99;
    .end

.frame 9
    .action:
        _global.namespace = {child: {value: input}};
        alias = _global.namespace.child;
        result = alias.value;
        alias.value = 23;
        alias_result = _global.namespace.child.value;
        after_operations = 99;
    .end

.frame 10
    .action:
        alias = _global;
        _global.value = input;
        result = alias.value;
        alias.value = 23;
        alias_result = _global.value;
        after_operations = 99;
    .end

.frame 11
    .action:
        result = _global.missing;
        after_operations = 99;
    .end

.frame 12
    .action:
        result = _global == _global;
        after_operations = 99;
    .end
.end
