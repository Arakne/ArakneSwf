.flash filename="increment_decrement.swf" bbox=1x1 fps=50 version=7

# Each frame independently tests one operator.
.frame 1
    .action:
        value = operand;
        value++;
        after_operations = 99;
    .end

.frame 2
    .action:
        value = operand;
        value--;
        after_operations = 99;
    .end
.end
