.flash filename="numeric_operations.swf" bbox=1x1 fps=50 version=7

# Each frame independently tests one numeric operator.
.frame 1
    .action:
        result = left / right;
        after_operations = 99;
    .end

.frame 2
    .action:
        result = left % right;
        after_operations = 99;
    .end

.frame 3
    .action:
        result = left * right;
        after_operations = 99;
    .end
.end
