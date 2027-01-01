.flash filename="if.swf" bbox=1x1 fps=50 version=7

.frame 1
    .action:
        optional = 0;
        if (condition) {
            optional = 1;
        }

        if (condition) {
            result = 11;
        } else {
            result = 22;
        }

        // Empty branches exercise zero offsets and still consume the condition.
        if (condition) {
        }

        if (condition) {
        } else {
        }

        after_if = 33;
    .end
.end
