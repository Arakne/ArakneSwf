.flash filename="jump.swf" bbox=1x1 fps=50 version=7

.frame 1
    .action:
        index = 0;
        total = 0;

        while (index < iterations) {
            if (index < 2) {
                total = total + 10;
            } else {
                total = total + index;
            }

            index = index + 1;
        }

        after_loop = 99;
    .end
.end
