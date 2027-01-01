.flash filename="if_backward.swf" bbox=1x1 fps=50 version=7

.frame 1
    .action:
        count = 0;
        total = 0;

        do {
            count = count + 1;
            total = total + count;
        } while (count < iterations);

        after_loop = 77;
    .end
.end
