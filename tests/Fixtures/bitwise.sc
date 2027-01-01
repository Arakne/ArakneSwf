.flash filename="bitwise.swf" bbox=1x1 fps=50 version=7

.frame 1
    .action:
        bit_and = left & right;
        bit_or = left | right;
        bit_xor = left ^ right;
        left_shift = left << right;
        right_shift = left >> right;
        unsigned_right_shift = left >>> right;
        after_operations = 99;
    .end
.end
